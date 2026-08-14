<?php

namespace App\Http\Controllers\Api;

use App\Models\Repository;
use App\Models\User;
use App\Services\GdrStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

use App\Models\RepositoryPush;
use App\Models\RepositoryTag;

class RepositoryController
{
    public function __construct(private GdrStorage $storage)
    {
    }

    public function me(Request $request)
    {
        return response()->json([
            'id' => $request->user()->id,
            'name' => $request->user()->name,
            'username' => $request->user()->username,
            'email' => $request->user()->email,
        ]);
    }

    public function index(Request $request)
    {
        $repos = Repository::with('owner')
            ->where('owner_id', $request->user()->id)
            ->orWhereHas('members', fn ($q) => $q->where('users.id', $request->user()->id))
            ->latest()
            ->get();

        return response()->json([
            'data' => $repos->map(fn ($r) => $this->resource($r)),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/'],
            'description' => ['nullable', 'string', 'max:500'],
            'visibility' => ['nullable', 'in:public,private'],
        ]);

        $slug = Str::lower($data['name']);

        $repo = Repository::create([
            'owner_id' => $request->user()->id,
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'visibility' => $data['visibility'] ?? 'private',
            'default_branch' => 'main',
        ]);

        try {
            $repo->load('owner');
            $this->storage->createRepository($repo);
        } catch (\Throwable $e) {
            $repo->delete();
            throw $e;
        }

        return response()->json($this->resource($repo), 201);
    }

    public function show(Request $request, string $owner, string $repository)
    {
        $repo = $this->findRepo($owner, $repository);
        $this->authorizeRead($request, $repo);

        return response()->json($this->resource($repo));
    }

    public function missingObjects(Request $request, string $owner, string $repository)
    {
        $repo = $this->findRepo($owner, $repository);
        abort_unless($repo->canWrite($request->user()), 403);

        $data = $request->validate([
            'hashes' => ['required', 'array', 'max:50000'],
            'hashes.*' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        $missing = [];

        foreach ($data['hashes'] as $hash) {
            if (!$this->storage->hasObject($repo, $hash)) {
                $missing[] = $hash;
            }
        }

        return response()->json(['missing' => $missing]);
    }

    public function storeObjects(Request $request, string $owner, string $repository)
    {
        $repo = $this->findRepo($owner, $repository);
        abort_unless($repo->canWrite($request->user()), 403);

        $data = $request->validate([
            'objects' => ['required', 'array', 'max:256'],
            'objects.*.hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'objects.*.data' => ['required', 'string'],
        ]);

        $stored = 0;

        foreach ($data['objects'] as $object) {
            $raw = base64_decode($object['data'], true);

            if ($raw === false) {
                throw new RuntimeException('Invalid object encoding.');
            }

            $this->storage->storeRawObject($repo, $object['hash'], $raw);
            $stored++;
        }

        return response()->json([
            'ok' => true,
            'stored' => $stored,
        ]);
    }

    public function storeObject(
        Request $request,
        string $owner,
        string $repository,
        string $hash
    ) {
        $repo = $this->findRepo($owner, $repository);
        abort_unless($repo->canWrite($request->user()), 403);
        $this->validateHash($hash);

        $raw = $request->getContent();
        $this->storage->storeRawObject($repo, $hash, $raw);

        return response()->json([
            'ok' => true,
            'hash' => $hash,
        ]);
    }

    public function getObject(
        Request $request,
        string $owner,
        string $repository,
        string $hash
    ) {
        $repo = $this->findRepo($owner, $repository);
        $this->authorizeRead($request, $repo);
        $this->validateHash($hash);

        $raw = $this->storage->readRawObject($repo, $hash);

        return response($raw, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) strlen($raw),
            'X-GDR-Object-Hash' => $hash,
        ]);
    }

    public function storeObjectChunk(
        Request $request,
        string $owner,
        string $repository,
        string $hash,
        int $index
    ) {
        $repo = $this->findRepo($owner, $repository);
        abort_unless($repo->canWrite($request->user()), 403);
        $this->validateHash($hash);
        abort_unless($index >= 0 && $index < 100000, 422);

        $this->storage->storeObjectChunk(
            $repo,
            $hash,
            $index,
            $request->getContent()
        );

        return response()->json([
            'ok' => true,
            'hash' => $hash,
            'chunk' => $index,
        ]);
    }

    public function completeObjectUpload(
        Request $request,
        string $owner,
        string $repository,
        string $hash
    ) {
        $repo = $this->findRepo($owner, $repository);
        abort_unless($repo->canWrite($request->user()), 403);
        $this->validateHash($hash);

        $data = $request->validate([
            'chunks' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $this->storage->completeObjectUpload(
            $repo,
            $hash,
            (int) $data['chunks']
        );

        return response()->json([
            'ok' => true,
            'hash' => $hash,
        ]);
    }

    public function push(
        Request $request,
        string $owner,
        string $repository
    ) {
        $repo = $this->findRepo(
            $owner,
            $repository
        );

        abort_unless(
            $repo->canWrite($request->user()),
            403
        );

        $data = $request->validate([
            'branch' => [
                'required',
                'string',
                'max:200',
                'regex:/^[A-Za-z0-9._\/-]+$/',
            ],
            'head' => [
                'required',
                'regex:/^[a-f0-9]{64}$/',
            ],
            'expected_old' => [
                'nullable',
                'regex:/^[a-f0-9]{64}$/',
            ],
            'force' => [
                'nullable',
                'boolean',
            ],
        ]);

        $force = (bool) (
            $data['force'] ?? false
        );

        /*
         * Force pushes are deliberately more restricted than
         * normal pushes.
         */
        if ($force) {
            abort_unless(
                $repo->canAdmin($request->user()),
                403,
                'Force push requires repository admin permission.'
            );
        }

        $ref = 'refs/heads/' . $data['branch'];

        $current = $this->storage->readRef(
            $repo,
            $ref
        );

        /*
         * Protect against somebody changing the remote between
         * the CLI reading it and attempting the push.
         */
        if (
            array_key_exists(
                'expected_old',
                $data
            )
            && ($data['expected_old'] ?? '') !== $current
        ) {
            return response()->json([
                'message' =>
                    'Remote branch changed. Pull before pushing.',
                'current' => $current,
            ], 409);
        }

        /*
         * Validate the new head and everything reachable from it
         * before changing the ref.
         */
        $this->storage->readCommit(
            $repo,
            $data['head']
        );

        $this->storage->reachableObjects(
            $repo,
            $data['head']
        );

        /*
         * Ordinary pushes MUST be fast-forward.
         *
         * A history rewrite is permitted only when the CLI sent
         * force=true and the authenticated user has admin rights.
         */
        if (
            ! $force
            && $current !== ''
            && ! $this->storage->isAncestor(
                $repo,
                $current,
                $data['head']
            )
        ) {
            return response()->json([
                'message' =>
                    'Non-fast-forward push rejected. Pull first or explicitly use --force.',
                'current' => $current,
            ], 409);
        }

        $this->storage->writeRef(
            $repo,
            $ref,
            $data['head']
        );

        /*
         * Keep the existing authenticated push audit trail.
         */
        RepositoryPush::create([
            'repository_id' => $repo->id,
            'user_id' => $request->user()->id,
            'branch' => $data['branch'],
            'commit_hash' => $data['head'],
            'previous_hash' =>
                $current !== ''
                    ? $current
                    : null,
        ]);

        return response()->json([
            'ok' => true,
            'branch' => $data['branch'],
            'head' => $data['head'],
            'forced' => $force,
        ]);
    }

    public function deleteBranch(Request $request, string $owner, string $repository)
    {
        $repo = $this->findRepo($owner, $repository);

        abort_unless($repo->canWrite($request->user()), 403);

        $data = $request->validate([
            'branch' => [
                'required',
                'string',
                'max:200',
                'regex:/^[A-Za-z0-9._\/-]+$/',
            ],
        ]);

        $branch = $data['branch'];

        if ($branch === $repo->default_branch) {
            return response()->json([
                'message' => 'The default branch cannot be deleted.',
            ], 422);
        }

        $ref = 'refs/heads/'.$branch;
        $current = $this->storage->readRef($repo, $ref);

        if ($current === '') {
            return response()->json([
                'message' => 'Branch does not exist.',
            ], 404);
        }

        $this->storage->deleteRef($repo, $ref);

        return response()->json([
            'ok' => true,
            'branch' => $branch,
        ]);
    }

    public function storeTag(
        Request $request,
        string $owner,
        string $repository
    ) {
        $repo = $this->findRepo($owner, $repository);

        abort_unless(
            $repo->canWrite($request->user()),
            403
        );

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:200',
                'regex:/^[A-Za-z0-9._\/-]+$/',
            ],
            'commit_hash' => [
                'required',
                'regex:/^[a-f0-9]{64}$/',
            ],
        ]);

        /*
         * The tag must point to a real commit already stored
         * in this repository.
         */
        $this->storage->readCommit(
            $repo,
            $data['commit_hash']
        );

        $ref = 'refs/tags/'.$data['name'];

        $current = $this->storage->readRef(
            $repo,
            $ref
        );

        /*
         * Tags are immutable by default.
         * Re-sending the same tag is harmless, but a tag cannot
         * silently be moved to a different commit.
         */
        if (
            $current !== ''
            && $current !== $data['commit_hash']
        ) {
            return response()->json([
                'message' => 'Tag already exists and points to a different commit.',
                'tag' => $data['name'],
                'current' => $current,
            ], 409);
        }

        if ($current === '') {
            $this->storage->writeRef(
                $repo,
                $ref,
                $data['commit_hash']
            );
        }

        RepositoryTag::firstOrCreate(
            [
                'repository_id' => $repo->id,
                'name' => $data['name'],
            ],
            [
                'user_id' => $request->user()->id,
                'commit_hash' => $data['commit_hash'],
            ]
        );

        return response()->json([
            'ok' => true,
            'tag' => $data['name'],
            'commit_hash' => $data['commit_hash'],
            'created' => $current === '',
        ]);
    }

    public function snapshot(Request $request, string $owner, string $repository)
    {
        $repo = $this->findRepo($owner, $repository);
        $this->authorizeRead($request, $repo);

        $branch = $request->query('branch', $repo->default_branch);
        $ref = 'refs/heads/'.$branch;
        $head = $this->storage->readRef($repo, $ref);

        return response()->json([
            'repository' => $this->resource($repo),
            'ref' => $ref,
            'head' => $head,
            'objects' => [],
        ]);
    }

    private function validateHash(string $hash): void
    {
        abort_unless(
            (bool) preg_match('/^[a-f0-9]{64}$/', $hash),
            422
        );
    }

    private function authorizeRead(Request $request, Repository $repo): void
    {
        abort_unless($repo->canRead($request->user()), 403);
    }

    private function findRepo(string $owner, string $slug): Repository
    {
        $user = User::where('username', $owner)->firstOrFail();

        return Repository::with('owner')
            ->where('owner_id', $user->id)
            ->where('slug', $slug)
            ->firstOrFail();
    }

    private function resource(Repository $repo): array
    {
        $repo->loadMissing('owner');

        $tags = $repo
            ->tags()
            ->orderBy('name')
            ->pluck(
                'commit_hash',
                'name'
            )
            ->all();

        return [
            'owner' => $repo->owner->username,
            'name' => $repo->name,
            'slug' => $repo->slug,
            'description' => $repo->description,
            'visibility' => $repo->visibility,
            'default_branch' => $repo->default_branch,

            'refs' => $this->storage->refs(
                $repo
            ),

            'tags' => $tags,

            'web_url' => url(
                '/'.$repo->owner->username.'/'.$repo->slug
            ),
        ];
    }
}
