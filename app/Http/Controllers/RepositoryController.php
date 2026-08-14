<?php

namespace App\Http\Controllers;

use App\Models\Repository;
use App\Models\User;
use App\Services\GdrStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\RepositoryPush;

class RepositoryController
{
    public function __construct(private GdrStorage $storage)
    {
    }

    public function index(Request $request)
    {
        $repos = Repository::with([
            'owner',
            'members',
        ])
            ->where(function ($query) use ($request) {
                $query
                    ->where('owner_id', $request->user()->id)
                    ->orWhereHas(
                        'members',
                        fn ($q) => $q->where(
                            'users.id',
                            $request->user()->id
                        )
                    );
            })
            ->latest()
            ->get();

        return view(
            'repositories.index',
            compact('repos')
        );
    }

    public function create()
    {
        return view('repositories.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                'regex:/^[A-Za-z0-9._-]+$/',
            ],
            'description' => [
                'nullable',
                'string',
                'max:500',
            ],
            'visibility' => [
                'required',
                'in:public,private',
            ],
        ]);

        $slug = Str::lower($data['name']);

        $repository = DB::transaction(function () use ($request, $data, $slug) {
            return Repository::create([
                'owner_id' => $request->user()->id,
                'name' => $data['name'],
                'slug' => $slug,
                'description' => $data['description'] ?? null,
                'visibility' => $data['visibility'],
                'default_branch' => 'main',
            ]);
        });

        try {
            $repository->load('owner');
            $this->storage->createRepository($repository);
        } catch (\Throwable $e) {
            $repository->delete();
            throw $e;
        }

        return redirect()->route(
            'repositories.show',
            [
                $request->user()->username,
                $repository->slug,
            ]
        );
    }

    public function show(
        Request $request,
        string $owner,
        string $repository
    ) {
        $repo = $this->findRepo($owner, $repository);

        abort_unless(
            $repo->visibility === 'public'
            || ($request->user() && $repo->canRead($request->user())),
            403
        );

        $branches = array_keys(
            $this->storage->refs($repo)
        );

        $branch = $request->query(
            'branch',
            $repo->default_branch
        );

        if (! in_array($branch, $branches, true)) {
            $branch = $repo->default_branch;
        }

        $tags = $repo
            ->tags()
            ->with('user')
            ->latest()
            ->get();

        $viewMode = 'branch';
        $viewLabel = $branch;
        $viewCommitHash = null;
        $selectedTag = null;

        $requestedTag = trim((string) $request->query('tag', ''));
        $requestedCommit = strtolower(
            trim((string) $request->query('commit', ''))
        );

        if ($requestedTag !== '') {
            $selectedTag = $tags->firstWhere(
                'name',
                $requestedTag
            );

            abort_unless($selectedTag, 404);

            $viewMode = 'tag';
            $viewLabel = $selectedTag->name;
            $viewCommitHash = $selectedTag->commit_hash;
        } elseif ($requestedCommit !== '') {
            abort_unless(
                (bool) preg_match(
                    '/^[a-f0-9]{64}$/',
                    $requestedCommit
                ),
                404
            );

            $viewMode = 'commit';
            $viewLabel = substr(
                $requestedCommit,
                0,
                12
            );
            $viewCommitHash = $requestedCommit;
        }

        /*
         * Historical snapshots can contain thousands of files.
         *
         * Do not load a second copy of the complete branch history while
         * viewing one of those snapshots. Older commits can contain vendor/
         * and other very large trees, which previously exhausted PHP's
         * 128 MB memory limit.
         */
        if ($viewCommitHash !== null) {
            try {
                $latestCommit = $this->storage->readCommit(
                    $repo,
                    $viewCommitHash
                );
            } catch (\Throwable $e) {
                abort(404);
            }

            $latestCommit['hash'] = $viewCommitHash;

            $files = $latestCommit['tree'] ?? [];
            ksort($files);

            $commits = [];
            $commitCount = $this->countCommitsOnBranch(
                $repo,
                $branch,
                500
            );

            $latestPush = RepositoryPush::with('user')
                ->where('repository_id', $repo->id)
                ->where('commit_hash', $viewCommitHash)
                ->latest()
                ->first();

            $pushesByCommit = collect();
            $fileHistory = [];
            $directoryHistory = [];

            return view(
                'repositories.show',
                compact(
                    'repo',
                    'branch',
                    'files',
                    'commits',
                    'commitCount',
                    'branches',
                    'tags',
                    'latestPush',
                    'latestCommit',
                    'pushesByCommit',
                    'fileHistory',
                    'directoryHistory',
                    'viewMode',
                    'viewLabel',
                    'viewCommitHash',
                    'selectedTag'
                )
            );
        }

        /*
         * Normal branch view keeps the existing detailed per-file history.
         */
        $files = $this->storage->filesAtBranch(
            $repo,
            $branch
        );

        $commits = $this->storage->commitHistory(
            $repo,
            $branch,
            500
        );

        $commitCount = count($commits);

        $latestPush = RepositoryPush::with('user')
            ->where('repository_id', $repo->id)
            ->where('branch', $branch)
            ->latest()
            ->first();

        $commitHashes = array_column(
            $commits,
            'hash'
        );

        $pushesByCommit = collect();

        if ($commitHashes !== []) {
            $pushesByCommit = RepositoryPush::with('user')
                ->where('repository_id', $repo->id)
                ->whereIn('commit_hash', $commitHashes)
                ->latest()
                ->get()
                ->unique('commit_hash')
                ->keyBy('commit_hash');
        }

        $fileHistory = [];

        $historyCount = count($commits);

        for ($i = 0; $i < $historyCount; $i++) {
            $commit = $commits[$i];

            $tree = $commit['tree'] ?? [];

            $parentTree = $commits[$i + 1]['tree']
                ?? [];

            foreach ($files as $path => $objectHash) {
                if (isset($fileHistory[$path])) {
                    continue;
                }

                $currentObject = $tree[$path] ?? null;
                $previousObject = $parentTree[$path] ?? null;

                if (
                    $currentObject === null
                    || $currentObject === $previousObject
                ) {
                    continue;
                }

                $push = $pushesByCommit->get(
                    $commit['hash']
                );

                $updatedBy = $push?->user?->username
                    ?? ($commit['author'] ?? 'Unknown');

                $fileHistory[$path] = [
                    'updated_by' => $updatedBy,

                    'timestamp' => (int) (
                        $commit['timestamp'] ?? 0
                    ),

                    'commit_hash' => $commit['hash'],

                    'message' => $commit['message']
                        ?? 'Update',
                ];
            }
        }

        $directoryHistory = [];

        foreach ($fileHistory as $path => $history) {
            $parts = explode('/', $path);

            array_pop($parts);

            $directory = '';

            foreach ($parts as $part) {
                $directory = $directory === ''
                    ? $part
                    : $directory.'/'.$part;

                if (
                    ! isset($directoryHistory[$directory])
                    || $history['timestamp']
                    > $directoryHistory[$directory]['timestamp']
                ) {
                    $directoryHistory[$directory] = $history;
                }
            }
        }

        $latestCommit = $commits[0] ?? null;

        return view(
            'repositories.show',
            compact(
                'repo',
                'branch',
                'files',
                'commits',
                'commitCount',
                'branches',
                'tags',
                'latestPush',
                'latestCommit',
                'pushesByCommit',
                'fileHistory',
                'directoryHistory',
                'viewMode',
                'viewLabel',
                'viewCommitHash',
                'selectedTag'
            )
        );
    }

    public function file(
        Request $request,
        string $owner,
        string $repository,
        string $path
    ) {
        $repo = $this->findRepo(
            $owner,
            $repository
        );

        abort_unless(
            $repo->visibility === 'public'
            || ($request->user() && $repo->canRead($request->user())),
            403
        );

        $branches = array_keys(
            $this->storage->refs($repo)
        );

        $branch = $request->query(
            'branch',
            $repo->default_branch
        );

        if (! in_array($branch, $branches, true)) {
            $branch = $repo->default_branch;
        }

        $viewMode = 'branch';
        $viewLabel = $branch;
        $viewCommitHash = null;

        $requestedTag = trim((string) $request->query('tag', ''));
        $requestedCommit = strtolower(
            trim((string) $request->query('commit', ''))
        );

        if ($requestedTag !== '') {
            $tag = $repo
                ->tags()
                ->where('name', $requestedTag)
                ->first();

            abort_unless($tag, 404);

            $viewMode = 'tag';
            $viewLabel = $tag->name;
            $viewCommitHash = $tag->commit_hash;
        } elseif ($requestedCommit !== '') {
            abort_unless(
                (bool) preg_match(
                    '/^[a-f0-9]{64}$/',
                    $requestedCommit
                ),
                404
            );

            $viewMode = 'commit';
            $viewLabel = substr(
                $requestedCommit,
                0,
                12
            );
            $viewCommitHash = $requestedCommit;
        }

        if ($viewCommitHash !== null) {
            try {
                $commit = $this->storage->readCommit(
                    $repo,
                    $viewCommitHash
                );
            } catch (\Throwable $e) {
                abort(404);
            }

            $files = $commit['tree'] ?? [];
        } else {
            $files = $this->storage->filesAtBranch(
                $repo,
                $branch
            );
        }

        abort_unless(
            isset($files[$path]),
            404
        );

        $content = $this->storage->readBlob(
            $repo,
            $files[$path]
        );

        return view(
            'repositories.file',
            compact(
                'repo',
                'branch',
                'path',
                'content',
                'viewMode',
                'viewLabel',
                'viewCommitHash'
            )
        );
    }

    public function destroy(
        Request $request,
        string $owner,
        string $repository
    ) {
        $repo = $this->findRepo(
            $owner,
            $repository
        );

        abort_unless(
            $repo->owner_id === $request->user()->id,
            403
        );

        $this->storage->deleteRepository($repo);

        $repo->delete();

        return redirect()->route(
            'repositories.index'
        );
    }

    public function settings(
        Request $request,
        string $owner,
        string $repository
    ) {
        $repo = $this->findRepo(
            $owner,
            $repository
        );

        abort_unless(
            $repo->canAdmin($request->user()),
            403
        );

        $repo->load('members');

        return view(
            'repositories.settings',
            compact('repo')
        );
    }

    public function addCollaborator(
        Request $request,
        string $owner,
        string $repository
    ) {
        $repo = $this->findRepo(
            $owner,
            $repository
        );

        abort_unless(
            $repo->canAdmin($request->user()),
            403
        );

        $data = $request->validate([
            'username' => [
                'required',
                'string',
                'exists:users,username',
            ],
            'role' => [
                'required',
                'in:read,write,admin',
            ],
        ]);

        $user = User::where(
            'username',
            $data['username']
        )->firstOrFail();

        if ($user->id === $repo->owner_id) {
            return back()->withErrors([
                'username' => 'The repository owner cannot be added as a collaborator.',
            ]);
        }

        $repo->members()->syncWithoutDetaching([
            $user->id => [
                'role' => $data['role'],
            ],
        ]);

        $repo->members()->updateExistingPivot(
            $user->id,
            [
                'role' => $data['role'],
            ]
        );

        return back()->with(
            'status',
            $user->username.' added as a collaborator.'
        );
    }

    public function removeCollaborator(
        Request $request,
        string $owner,
        string $repository,
        User $user
    ) {
        $repo = $this->findRepo(
            $owner,
            $repository
        );

        abort_unless(
            $repo->canAdmin($request->user()),
            403
        );

        $repo->members()->detach(
            $user->id
        );

        return back()->with(
            'status',
            $user->username.' removed from collaborators.'
        );
    }

    private function countCommitsOnBranch(
        Repository $repo,
        string $branch,
        int $limit = 500
    ): int {
        $hash = $this->storage->readRef(
            $repo,
            'refs/heads/'.$branch
        );

        $count = 0;

        while ($hash !== '' && $count < $limit) {
            $commit = $this->storage->readCommit(
                $repo,
                $hash
            );

            $count++;
            $hash = $commit['parents'][0] ?? '';

            unset($commit);
        }

        return $count;
    }

    private function commitHistoryFromHash(
        Repository $repo,
        string $hash,
        int $limit = 500
    ): array {
        $rows = [];

        while ($hash !== '' && count($rows) < $limit) {
            $commit = $this->storage->readCommit(
                $repo,
                $hash
            );

            $commit['hash'] = $hash;
            $rows[] = $commit;

            $hash = $commit['parents'][0] ?? '';
        }

        return $rows;
    }

    private function findRepo(
        string $owner,
        string $slug
    ): Repository {
        $user = User::where(
            'username',
            $owner
        )->firstOrFail();

        return Repository::with('owner')
            ->where('owner_id', $user->id)
            ->where('slug', $slug)
            ->firstOrFail();
    }
}
