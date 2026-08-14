<?php
namespace App\Services;

use App\Models\Repository;
use RuntimeException;

class GdrStorage
{
    public function root(): string
    {
        return rtrim((string) config('gdr.repository_root'), DIRECTORY_SEPARATOR);
    }

    public function createRepository(Repository $repository): void
    {
        $path = $this->repositoryPath($repository);
        if (is_dir($path)) {
            throw new RuntimeException('Repository directory already exists.');
        }
        foreach (['objects', 'refs/heads', 'refs/tags'] as $part) {
            if (! is_dir($path.'/'.$part) && ! mkdir($path.'/'.$part, 0775, true) && ! is_dir($path.'/'.$part)) {
                throw new RuntimeException('Unable to create repository directory.');
            }
        }
        file_put_contents($path.'/HEAD', "refs/heads/{$repository->default_branch}\n");
        file_put_contents($path.'/refs/heads/'.$repository->default_branch, '');
        file_put_contents($path.'/config.json', json_encode([
            'version' => 1,
            'default_branch' => $repository->default_branch,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    public function deleteRepository(Repository $repository): void
    {
        $path = $this->repositoryPath($repository);
        if (! is_dir($path)) return;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($path);
    }

    public function repositoryPath(Repository $repository): string
    {
        $owner = $repository->relationLoaded('owner') ? $repository->owner : $repository->owner()->firstOrFail();
        return $this->root().'/'.$this->safe($owner->username).'/'.$this->safe($repository->slug);
    }

    public function readRef(Repository $repository, string $ref): string
    {
        $path = $this->repositoryPath($repository).'/'.$this->safeRef($ref);
        return is_file($path) ? trim((string) file_get_contents($path)) : '';
    }

    public function writeRef(Repository $repository, string $ref, string $hash): void
    {
        if ($hash !== '' && ! preg_match('/^[a-f0-9]{64}$/', $hash)) throw new RuntimeException('Invalid object hash.');
        $path = $this->repositoryPath($repository).'/'.$this->safeRef($ref);
        if (! is_dir(dirname($path))) mkdir(dirname($path), 0775, true);
        file_put_contents($path, $hash === '' ? '' : $hash."\n", LOCK_EX);
    }

    public function deleteRef(Repository $repository, string $ref): void
    {
        $path = $this->repositoryPath($repository).'/'.$this->safeRef($ref);

        if (is_file($path) && ! unlink($path)) {
            throw new RuntimeException('Unable to delete ref.');
        }

        // Remove empty directories created by branch names such as feature/test-feature.
        $headsRoot = $this->repositoryPath($repository).'/refs/heads';
        $directory = dirname($path);

        while (
            $directory !== $headsRoot
            && str_starts_with($directory, $headsRoot.'/')
            && is_dir($directory)
        ) {
            $items = array_diff(scandir($directory), ['.', '..']);

            if ($items !== []) {
                break;
            }

            rmdir($directory);
            $directory = dirname($directory);
        }
    }


    public function refs(Repository $repository): array
    {
        $base = $this->repositoryPath($repository).'/refs/heads';
        if (! is_dir($base)) return [];
        $refs = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $item) {
            if (! $item->isFile()) continue;
            $name = str_replace('\\', '/', substr($item->getPathname(), strlen($base) + 1));
            $refs[$name] = trim((string) file_get_contents($item->getPathname()));
        }
        ksort($refs);
        return $refs;
    }

    public function tags(Repository $repository): array
    {
        $base = $this->repositoryPath($repository).'/refs/tags';

        if (! is_dir($base)) {
            return [];
        }

        $tags = [];

        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $base,
                \FilesystemIterator::SKIP_DOTS
            )
        );

        foreach ($it as $item) {
            if (! $item->isFile()) {
                continue;
            }

            $name = str_replace(
                '\\',
                '/',
                substr(
                    $item->getPathname(),
                    strlen($base) + 1
                )
            );

            $tags[$name] = trim(
                (string) file_get_contents(
                    $item->getPathname()
                )
            );
        }

        ksort($tags);

        return $tags;
    }

    public function hasObject(Repository $repository, string $hash): bool
    {
        return is_file($this->objectPath($repository, $hash));
    }

    public function storeRawObject(Repository $repository, string $expectedHash, string $raw): void
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $expectedHash)) throw new RuntimeException('Invalid object hash.');
        $actual = hash('sha256', $raw);
        if (! hash_equals($expectedHash, $actual)) throw new RuntimeException("Object hash mismatch for {$expectedHash}.");
        $path = $this->objectPath($repository, $expectedHash);
        if (is_file($path)) return;
        if (! is_dir(dirname($path))) mkdir(dirname($path), 0775, true);
        $tmp = $path.'.'.bin2hex(random_bytes(6)).'.tmp';
        file_put_contents($tmp, $raw, LOCK_EX);
        chmod($tmp, 0444);
        rename($tmp, $path);
    }

    public function storeObjectChunk(Repository $repository, string $expectedHash, int $index, string $raw): void
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $expectedHash)) throw new RuntimeException('Invalid object hash.');
        if ($index < 0 || $index > 99999) throw new RuntimeException('Invalid chunk index.');
        if (strlen($raw) > 3 * 1024 * 1024) throw new RuntimeException('GDR upload chunk is too large.');

        $dir = $this->repositoryPath($repository).'/.uploads/'.$expectedHash;
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('Unable to create GDR upload directory.');
        }
        $path = $dir.'/'.sprintf('%06d', $index).'.part';
        if (file_put_contents($path, $raw, LOCK_EX) === false) {
            throw new RuntimeException('Unable to store GDR upload chunk.');
        }
    }

    public function completeObjectUpload(Repository $repository, string $expectedHash, int $chunks): void
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $expectedHash)) throw new RuntimeException('Invalid object hash.');
        if ($chunks < 1 || $chunks > 100000) throw new RuntimeException('Invalid chunk count.');
        if ($this->hasObject($repository, $expectedHash)) {
            $this->cleanupUpload($repository, $expectedHash);
            return;
        }

        $dir = $this->repositoryPath($repository).'/.uploads/'.$expectedHash;
        if (! is_dir($dir)) throw new RuntimeException('GDR upload was not found.');

        $target = $this->objectPath($repository, $expectedHash);
        if (! is_dir(dirname($target))) mkdir(dirname($target), 0775, true);
        $tmp = $target.'.'.bin2hex(random_bytes(6)).'.tmp';
        $out = fopen($tmp, 'wb');
        if ($out === false) throw new RuntimeException('Unable to create GDR object.');
        $ctx = hash_init('sha256');

        try {
            for ($i = 0; $i < $chunks; $i++) {
                $part = $dir.'/'.sprintf('%06d', $i).'.part';
                if (! is_file($part)) throw new RuntimeException("Missing GDR upload chunk {$i}.");
                $in = fopen($part, 'rb');
                if ($in === false) throw new RuntimeException("Unable to read GDR upload chunk {$i}.");
                while (! feof($in)) {
                    $buffer = fread($in, 1024 * 1024);
                    if ($buffer === false) {
                        fclose($in);
                        throw new RuntimeException("Unable to read GDR upload chunk {$i}.");
                    }
                    if ($buffer === '') continue;
                    hash_update($ctx, $buffer);
                    if (fwrite($out, $buffer) === false) {
                        fclose($in);
                        throw new RuntimeException('Unable to assemble GDR object.');
                    }
                }
                fclose($in);
            }
            fclose($out);
            $out = null;

            $actual = hash_final($ctx);
            if (! hash_equals($expectedHash, $actual)) {
                @unlink($tmp);
                throw new RuntimeException("Object hash mismatch for {$expectedHash}.");
            }
            chmod($tmp, 0444);
            if (! rename($tmp, $target)) throw new RuntimeException('Unable to finalise GDR object.');
            $this->cleanupUpload($repository, $expectedHash);
        } catch (\Throwable $e) {
            if (is_resource($out)) fclose($out);
            @unlink($tmp);
            throw $e;
        }
    }

    public function readRawObject(Repository $repository, string $hash): string
    {
        $path = $this->objectPath($repository, $hash);
        if (! is_file($path)) throw new RuntimeException("Missing GDR object {$hash}.");
        return (string) file_get_contents($path);
    }

    public function readObject(Repository $repository, string $hash): array
    {
        $raw = $this->readRawObject($repository, $hash);
        $pos = strpos($raw, "\n");
        if ($pos === false || $pos < 1) throw new RuntimeException('Corrupt GDR object.');
        return [substr($raw, 0, $pos), substr($raw, $pos + 1)];
    }

    public function readCommit(Repository $repository, string $hash): array
    {
        if ($hash === '') return ['tree' => [], 'parents' => [], 'message' => ''];
        [$type, $payload] = $this->readObject($repository, $hash);
        if ($type !== 'commit') throw new RuntimeException("Object {$hash} is not a commit.");
        $commit = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        $commit['tree'] ??= [];
        $commit['parents'] ??= [];
        return $commit;
    }

    public function readBlob(Repository $repository, string $hash): string
    {
        [$type, $payload] = $this->readObject($repository, $hash);
        if ($type !== 'blob') throw new RuntimeException("Object {$hash} is not a blob.");
        return $payload;
    }

    public function isAncestor(Repository $repository, string $ancestor, string $descendant): bool
    {
        if ($ancestor === '') return true;
        if ($ancestor === $descendant) return true;
        $queue = [$descendant]; $seen = [];
        while ($queue) {
            $hash = array_shift($queue);
            if ($hash === '' || isset($seen[$hash])) continue;
            $seen[$hash] = true;
            if ($hash === $ancestor) return true;
            $commit = $this->readCommit($repository, $hash);
            foreach ($commit['parents'] as $parent) $queue[] = $parent;
        }
        return false;
    }

    public function reachableObjects(
        Repository $repository,
        string $head
    ): array {
        if ($head === '') {
            return [];
        }

        $queue = [$head];
        $queueIndex = 0;

        $seen = [];
        $hashes = [];

        while ($queueIndex < count($queue)) {
            $hash = $queue[$queueIndex++];

            if ($hash === '' || isset($seen[$hash])) {
                continue;
            }

            $seen[$hash] = true;
            $hashes[] = $hash;

            $commit = $this->readCommit(
                $repository,
                $hash
            );

            foreach ($commit['tree'] as $blobHash) {
                if ($blobHash === '' || isset($seen[$blobHash])) {
                    continue;
                }

                if (!$this->hasObject($repository, $blobHash)) {
                    throw new RuntimeException(
                        'Missing object: '.$blobHash
                    );
                }

                $seen[$blobHash] = true;
                $hashes[] = $blobHash;
            }

            foreach ($commit['parents'] as $parent) {
                if ($parent !== '' && !isset($seen[$parent])) {
                    $queue[] = $parent;
                }
            }

            unset($commit);
        }

        return $hashes;
    }

    public function commitHistory(Repository $repository, string $branch, int $limit = 30): array
    {
        $hash = $this->readRef($repository, 'refs/heads/'.$branch);
        $rows = [];
        while ($hash !== '' && count($rows) < $limit) {
            $commit = $this->readCommit($repository, $hash);
            $commit['hash'] = $hash;
            $rows[] = $commit;
            $hash = $commit['parents'][0] ?? '';
        }
        return $rows;
    }

    public function filesAtBranch(Repository $repository, string $branch): array
    {
        $hash = $this->readRef($repository, 'refs/heads/'.$branch);
        if ($hash === '') return [];
        $commit = $this->readCommit($repository, $hash);
        ksort($commit['tree']);
        return $commit['tree'];
    }

    private function cleanupUpload(Repository $repository, string $hash): void
    {
        $dir = $this->repositoryPath($repository).'/.uploads/'.$hash;
        if (! is_dir($dir)) return;
        foreach (glob($dir.'/*.part') ?: [] as $part) @unlink($part);
        @rmdir($dir);
        @rmdir(dirname($dir));
    }

    private function objectPath(Repository $repository, string $hash): string
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $hash)) throw new RuntimeException('Invalid object hash.');
        return $this->repositoryPath($repository).'/objects/'.substr($hash, 0, 2).'/'.substr($hash, 2);
    }

    private function safe(string $value): string
    {
        if (! preg_match('/^[A-Za-z0-9._-]+$/', $value)) throw new RuntimeException('Unsafe repository path component.');
        return $value;
    }

    private function safeRef(string $ref): string
    {
        if (! str_starts_with($ref, 'refs/') || str_contains($ref, '..') || preg_match('/[~^:?*\\[\\]\\\\]/', $ref)) {
            throw new RuntimeException('Invalid ref.');
        }
        return str_replace('\\', '/', $ref);
    }
}
