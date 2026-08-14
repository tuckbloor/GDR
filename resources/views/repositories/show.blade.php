@extends('layout', ['title' => $repo->owner->username.'/'.$repo->name])

@section('content')

    @php
        $access = null;

        if (auth()->check()) {
            if ($repo->isOwner(auth()->user())) {
                $access = 'Owner';
            } else {
                $member = $repo->members()
                    ->whereKey(auth()->id())
                    ->first();

                $access = $member
                    ? ucfirst($member->pivot->role).' access'
                    : 'Read access';
            }
        }

        $activeTab = request('tab', 'code');

        if (!in_array($activeTab, ['code', 'commits', 'tags'], true)) {
            $activeTab = 'code';
        }

        $repoUrl = route('repositories.show', [
            $repo->owner->username,
            $repo->slug,
        ]);

        $historicalView = ($viewMode ?? 'branch') !== 'branch';

        $codeQuery = [
            'branch' => $branch,
            'tab' => 'code',
        ];

        $fileVersionQuery = [
            'branch' => $branch,
        ];

        if (($viewMode ?? 'branch') === 'commit' && $viewCommitHash) {
            $codeQuery['commit'] = $viewCommitHash;
            $fileVersionQuery['commit'] = $viewCommitHash;
        } elseif (($viewMode ?? 'branch') === 'tag' && $viewLabel) {
            $codeQuery['tag'] = $viewLabel;
            $fileVersionQuery['tag'] = $viewLabel;
        }

        $treeRows = [];
        $historicalDirectories = [];
        $historicalFiles = [];
        $historicalPath = trim((string) request('path', ''), '/');
        $historicalParentPath = '';

        if ($historicalView) {
            /*
             * Large historical commits may contain many thousands of files.
             * Only build the directory currently being viewed instead of
             * rendering the entire historical tree into one HTML response.
             */
            $prefix = $historicalPath !== ''
                ? $historicalPath.'/'
                : '';

            foreach ($files as $path => $hash) {
                if (
                    $prefix !== ''
                    && !str_starts_with($path, $prefix)
                ) {
                    continue;
                }

                $relative = $prefix !== ''
                    ? substr($path, strlen($prefix))
                    : $path;

                if ($relative === '') {
                    continue;
                }

                if (str_contains($relative, '/')) {
                    $directoryName = explode(
                        '/',
                        $relative,
                        2
                    )[0];

                    $directoryPath = $historicalPath === ''
                        ? $directoryName
                        : $historicalPath.'/'.$directoryName;

                    $historicalDirectories[$directoryName]
                        = $directoryPath;

                    continue;
                }

                $historicalFiles[$relative] = [
                    'path' => $path,
                    'hash' => $hash,
                ];
            }

            ksort($historicalDirectories);
            ksort($historicalFiles);

            if ($historicalPath !== '') {
                $parts = explode(
                    '/',
                    $historicalPath
                );

                array_pop($parts);

                $historicalParentPath = implode(
                    '/',
                    $parts
                );
            }
        } else {
            /*
             * Normal branch browsing keeps the expandable tree.
             */
            $directories = [];

            foreach ($files as $path => $hash) {
                $parts = explode('/', $path);

                if (count($parts) <= 1) {
                    continue;
                }

                array_pop($parts);

                $directoryPath = '';

                foreach ($parts as $part) {
                    $parentPath = $directoryPath;

                    $directoryPath = $directoryPath === ''
                        ? $part
                        : $directoryPath.'/'.$part;

                    if (!isset($directories[$directoryPath])) {
                        $directories[$directoryPath] = [
                            'type' => 'directory',
                            'path' => $directoryPath,
                            'name' => $part,
                            'parent' => $parentPath,
                        ];
                    }
                }
            }

            $children = [];

            foreach ($directories as $directory) {
                $children[$directory['parent']][] = $directory;
            }

            foreach ($files as $path => $hash) {
                $parent = str_contains($path, '/')
                    ? substr($path, 0, strrpos($path, '/'))
                    : '';

                $name = str_contains($path, '/')
                    ? substr($path, strrpos($path, '/') + 1)
                    : $path;

                $children[$parent][] = [
                    'type' => 'file',
                    'path' => $path,
                    'name' => $name,
                    'parent' => $parent,
                    'hash' => $hash,
                ];
            }

            foreach ($children as &$group) {
                usort($group, function ($a, $b) {
                    if ($a['type'] !== $b['type']) {
                        return $a['type'] === 'directory' ? -1 : 1;
                    }

                    return strcasecmp($a['name'], $b['name']);
                });
            }
            unset($group);

            $walkTree = function ($parent = '', $depth = 0) use (&$walkTree, &$treeRows, $children) {
                foreach ($children[$parent] ?? [] as $item) {
                    $item['depth'] = $depth;
                    $treeRows[] = $item;

                    if ($item['type'] === 'directory') {
                        $walkTree($item['path'], $depth + 1);
                    }
                }
            };

            $walkTree();
        }

        $latestCommitMessage = $latestCommit['message'] ?? 'Repository update';
        $cloneCommand = 'gdr clone '.$repo->owner->username.'/'.$repo->slug;
    @endphp

    <style>
        .repo-page {
            display: grid;
            gap: 18px;
        }

        .repo-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
        }

        .repo-title-row {
            display: flex;
            align-items: center;
            gap: 9px;
            flex-wrap: wrap;
        }

        .repo-actions {
            display: flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap;
        }

        .repo-workspace {
            padding: 0 !important;
            overflow: hidden;
        }

        /* Deliberately obvious tabs: boxed, separated, and active with both fill + underline. */
        .repo-tabs {
            display: flex;
            gap: 8px;
            align-items: stretch;
            padding: 14px 18px 0;
            border-bottom: 1px solid #d8dee4;
            overflow-x: auto;
        }

        .repo-tab {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 11px 16px;
            border: 1px solid #d8dee4;
            border-bottom: 3px solid transparent;
            border-radius: 8px 8px 0 0;
            text-decoration: none;
            font-weight: 800;
            white-space: nowrap;
            background: rgba(127, 127, 127, .035);
        }

        .repo-tab.active {
            background: rgba(127, 127, 127, .10);
            border-bottom-color: currentColor;
        }

        .repo-tab-symbol {
            font-size: 14px;
            line-height: 1;
        }

        .repo-tab-count {
            display: inline-flex;
            min-width: 24px;
            height: 24px;
            padding: 0 7px;
            align-items: center;
            justify-content: center;
            border: 1px solid #c9d1d9;
            border-radius: 999px;
            font-size: 12px;
        }

        .repo-tab-body {
            padding: 18px 22px 22px;
        }

        .repo-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        .repo-toolbar-left,
        .repo-toolbar-right {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .repo-clone-wrap {
            display: flex;
            align-items: stretch;
            gap: 0;
            max-width: 520px;
        }

        .repo-clone-command {
            padding: 10px 13px;
            border: 1px solid #d8dee4;
            border-right: 0;
            border-radius: 7px 0 0 7px;
            font-family: monospace;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            background: rgba(127, 127, 127, .04);
        }

        .repo-copy-btn {
            border-radius: 0 7px 7px 0 !important;
        }

        .repo-update {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            align-items: center;
            padding: 13px 15px;
            border: 1px solid #d8dee4;
            border-radius: 8px;
            margin-bottom: 14px;
        }

        .repo-update-main {
            min-width: 0;
        }

        .repo-update-title {
            display: flex;
            align-items: center;
            gap: 9px;
            flex-wrap: wrap;
        }

        .repo-update-meta {
            display: flex;
            align-items: center;
            gap: 18px;
            flex-wrap: wrap;
            margin-top: 6px;
        }

        .repo-hash {
            font-family: monospace;
            white-space: nowrap;
        }

        .repo-history-path {
            display: flex;
            align-items: center;
            gap: 7px;
            flex-wrap: wrap;
            margin: 0 0 12px;
        }

        .repo-history-path a {
            text-decoration: none;
            font-weight: 700;
        }

        .repo-browser {
            overflow-x: auto;
            border: 1px solid #d8dee4;
            border-radius: 8px;
        }

        .repo-browser table {
            width: 100%;
            border-collapse: collapse;
        }

        .repo-browser th {
            padding: 10px 12px;
            text-align: left;
            border-bottom: 1px solid #d8dee4;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: .04em;
            white-space: nowrap;
        }

        .repo-browser td {
            padding: 10px 12px;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: middle;
        }

        .repo-browser tr:last-child td {
            border-bottom: 0;
        }

        .repo-browser tbody tr:hover {
            background: rgba(127, 127, 127, .05);
        }

        .repo-tree-row[data-depth]:not([data-depth="0"]) {
            display: none;
        }

        .repo-name-cell {
            min-width: 300px;
        }

        .repo-tree-name {
            display: flex;
            align-items: center;
            min-width: 0;
        }

        .repo-tree-indent {
            flex: 0 0 auto;
        }

        .repo-dir-toggle {
            appearance: none;
            border: 0;
            background: transparent;
            padding: 3px 5px 3px 0;
            margin: 0;
            font: inherit;
            color: inherit;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            min-width: 0;
            font-weight: 800;
        }

        .repo-dir-toggle:hover .repo-dir-name {
            text-decoration: underline;
        }

        .repo-triangle {
            display: inline-block;
            width: 14px;
            text-align: center;
            transition: transform .12s ease;
            font-size: 13px;
        }

        .repo-dir-toggle[aria-expanded="true"] .repo-triangle {
            transform: rotate(90deg);
        }

        .repo-dir-name,
        .repo-file-name {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .repo-file-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-weight: 650;
            min-width: 0;
        }

        .repo-file-mark {
            display: inline-block;
            width: 14px;
            text-align: center;
            font-weight: 900;
        }

        .repo-message-cell {
            min-width: 230px;
            max-width: 420px;
        }

        .repo-user-cell {
            min-width: 135px;
            white-space: nowrap;
        }

        .repo-date-cell {
            min-width: 155px;
            white-space: nowrap;
        }

        .repo-version-banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            padding: 12px 14px;
            margin-bottom: 14px;
            border: 2px solid currentColor;
            border-radius: 8px;
        }

        .repo-version-main {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .repo-version-mark {
            font-weight: 900;
            font-size: 18px;
        }

        .repo-history-row {
            padding: 15px 0;
            border-bottom: 1px solid #e5e7eb;
        }

        .repo-history-row:last-child {
            border-bottom: 0;
        }

        .repo-history-top {
            display: flex;
            gap: 14px;
            justify-content: space-between;
            flex-wrap: wrap;
        }

        .repo-history-meta {
            margin-top: 8px;
            display: flex;
            gap: 18px;
            align-items: center;
            flex-wrap: wrap;
        }

        .repo-section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        @media (max-width: 760px) {
            .repo-tab-body {
                padding: 16px;
            }

            .repo-clone-wrap {
                width: 100%;
                max-width: none;
            }

            .repo-clone-command {
                flex: 1 1 auto;
            }

            .repo-browser th:nth-child(2),
            .repo-browser td:nth-child(2) {
                display: none;
            }
        }
    </style>

    <div class="repo-page">

        {{-- Repository heading --}}
        <div class="card">

            <div class="repo-head">

                <div>
                    <div class="repo-title-row">
                        <h1 style="margin:0">
                            {{ $repo->owner->username }}/{{ $repo->name }}
                        </h1>

                        <span class="pill">
                            {{ ucfirst($repo->visibility) }}
                        </span>

                        @if($access)
                            <span class="pill">
                                {{ $access }}
                            </span>
                        @endif
                    </div>

                    @if($repo->description)
                        <p class="muted" style="margin:12px 0 0">
                            {{ $repo->description }}
                        </p>
                    @endif
                </div>

                <div class="repo-actions">

                    @if(auth()->check() && $repo->canAdmin(auth()->user()))
                        <a
                            class="btn"
                            href="{{ route('repositories.settings', [
                                $repo->owner->username,
                                $repo->slug
                            ]) }}"
                        >
                            Settings
                        </a>
                    @endif

                    @if(auth()->check() && $repo->isOwner(auth()->user()))
                        <form
                            class="inline"
                            method="POST"
                            action="{{ route('repositories.destroy', [
                                $repo->owner->username,
                                $repo->slug
                            ]) }}"
                            onsubmit="return confirm('Delete repository?')"
                        >
                            @csrf
                            @method('DELETE')

                            <button class="btn danger">
                                Delete
                            </button>
                        </form>
                    @endif

                </div>

            </div>

        </div>


        {{-- Main repository workspace --}}
        <div class="card repo-workspace">

            <nav class="repo-tabs" aria-label="Repository sections">

                <a
                    class="repo-tab {{ $activeTab === 'code' ? 'active' : '' }}"
                    href="{{ $repoUrl.'?'.http_build_query($codeQuery) }}"
                >
                    <span class="repo-tab-symbol">⌘</span>
                    <span>Code</span>
                    <span class="repo-tab-count">{{ count($files) }}</span>
                </a>

                <a
                    class="repo-tab {{ $activeTab === 'commits' ? 'active' : '' }}"
                    href="{{ $repoUrl.'?'.http_build_query([
                        'branch' => $branch,
                        'tab' => 'commits',
                    ]) }}"
                >
                    <span class="repo-tab-symbol">◷</span>
                    <span>Commits</span>
                    <span class="repo-tab-count">{{ $commitCount ?? count($commits) }}</span>
                </a>

                <a
                    class="repo-tab {{ $activeTab === 'tags' ? 'active' : '' }}"
                    href="{{ $repoUrl.'?'.http_build_query([
                        'branch' => $branch,
                        'tab' => 'tags',
                    ]) }}"
                >
                    <span class="repo-tab-symbol">◆</span>
                    <span>Tags / Releases</span>
                    <span class="repo-tab-count">{{ $tags->count() }}</span>
                </a>

            </nav>


            <div class="repo-tab-body">

                @if($activeTab === 'code')

                    <div class="repo-toolbar">

                        <div class="repo-toolbar-left">

                            <form method="GET">
                                <input type="hidden" name="tab" value="code">

                                <select
                                    class="input"
                                    name="branch"
                                    onchange="this.form.submit()"
                                >
                                    @foreach($branches as $b)
                                        <option
                                            value="{{ $b }}"
                                            @selected($b === $branch)
                                        >
                                            {{ $b }}
                                        </option>
                                    @endforeach
                                </select>
                            </form>

                            <span class="pill">
                                {{ count($branches) }}
                                {{ count($branches) === 1 ? 'branch' : 'branches' }}
                            </span>

                            <span class="pill">
                                {{ $tags->count() }}
                                {{ $tags->count() === 1 ? 'tag' : 'tags' }}
                            </span>

                        </div>

                        <div class="repo-toolbar-right">

                            <div class="repo-clone-wrap">
                                <div
                                    class="repo-clone-command"
                                    id="repo-clone-command"
                                    title="{{ $cloneCommand }}"
                                >
                                    {{ $cloneCommand }}
                                </div>

                                <button
                                    type="button"
                                    class="btn repo-copy-btn"
                                    id="repo-copy-button"
                                    onclick="copyGdrCloneCommand()"
                                >
                                    Copy
                                </button>
                            </div>

                        </div>

                    </div>

                    @if($historicalView)
                        <div class="repo-version-banner">
                            <div class="repo-version-main">
                                <span class="repo-version-mark">◷</span>

                                <strong>
                                    Viewing historical
                                    {{ $viewMode === 'tag' ? 'tag' : 'commit' }}
                                </strong>

                                <span class="pill">
                                    {{ $viewMode === 'tag' ? $viewLabel : substr($viewCommitHash, 0, 12) }}
                                </span>

                                @if($viewMode === 'tag')
                                    <span class="repo-hash muted">
                                        {{ substr($viewCommitHash, 0, 12) }}
                                    </span>
                                @endif
                            </div>

                            <a
                                class="btn"
                                href="{{ $repoUrl.'?'.http_build_query([
                                    'branch' => $branch,
                                    'tab' => 'code',
                                ]) }}"
                            >
                                Return to {{ $branch }}
                            </a>
                        </div>
                    @endif


                    <div class="repo-update">

                        <div class="repo-update-main">

                            <div class="repo-update-title">
                                <strong>
                                    {{ $latestCommitMessage }}
                                </strong>

                                <span class="pill">
                                    @if($viewMode === 'tag')
                                        Tag: {{ $viewLabel }}
                                    @elseif($viewMode === 'commit')
                                        Commit: {{ substr($viewCommitHash, 0, 12) }}
                                    @else
                                        {{ $branch }}
                                    @endif
                                </span>
                            </div>

                            <div class="repo-update-meta">

                                @if($latestPush)
                                    <span>
                                        <span class="muted">Pushed by</span>
                                        <strong>
                                            {{ $latestPush->user?->username ?? 'Unknown' }}
                                        </strong>
                                    </span>

                                    <span>
                                        <span class="muted">Updated</span>
                                        <strong>
                                            {{ $latestPush->created_at->format('d M Y H:i') }}
                                        </strong>
                                    </span>
                                @elseif($latestCommit)
                                    <span>
                                        <span class="muted">Committed by</span>
                                        <strong>
                                            {{ $latestCommit['author'] ?? 'Unknown' }}
                                        </strong>
                                    </span>

                                    @if(isset($latestCommit['timestamp']))
                                        <span>
                                            <span class="muted">Updated</span>
                                            <strong>
                                                {{ date('d M Y H:i', $latestCommit['timestamp']) }}
                                            </strong>
                                        </span>
                                    @endif
                                @endif

                            </div>

                        </div>

                        @if($latestCommit)
                            <span class="repo-hash muted">
                                {{ substr($latestCommit['hash'], 0, 12) }}
                            </span>
                        @endif

                    </div>


                    @if($historicalView)

                        <div class="repo-history-path">
                            <strong>Path:</strong>

                            <a
                                href="{{ $repoUrl.'?'.http_build_query($codeQuery) }}"
                            >
                                root
                            </a>

                            @if($historicalPath !== '')
                                @php
                                    $crumbPath = '';
                                @endphp

                                @foreach(explode('/', $historicalPath) as $crumb)
                                    @php
                                        $crumbPath = $crumbPath === ''
                                            ? $crumb
                                            : $crumbPath.'/'.$crumb;
                                    @endphp

                                    <span>/</span>

                                    <a
                                        href="{{ $repoUrl.'?'.http_build_query(
                                            array_merge(
                                                $codeQuery,
                                                ['path' => $crumbPath]
                                            )
                                        ) }}"
                                    >
                                        {{ $crumb }}
                                    </a>
                                @endforeach
                            @endif
                        </div>

                        <div class="repo-browser">

                            <table>

                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Snapshot item</th>
                                        <th>Object</th>
                                        <th></th>
                                    </tr>
                                </thead>

                                <tbody>

                                    @if($historicalPath !== '')
                                        <tr>
                                            <td class="repo-name-cell">
                                                <a
                                                    class="repo-file-link"
                                                    href="{{ $repoUrl.'?'.http_build_query(
                                                        array_merge(
                                                            $codeQuery,
                                                            ['path' => $historicalParentPath]
                                                        )
                                                    ) }}"
                                                >
                                                    <span class="repo-file-mark">↑</span>
                                                    <span class="repo-file-name">..</span>
                                                </a>
                                            </td>

                                            <td class="muted">
                                                Parent directory
                                            </td>

                                            <td></td>
                                            <td></td>
                                        </tr>
                                    @endif

                                    @foreach($historicalDirectories as $directoryName => $directoryPath)
                                        <tr>
                                            <td class="repo-name-cell">
                                                <a
                                                    class="repo-file-link"
                                                    href="{{ $repoUrl.'?'.http_build_query(
                                                        array_merge(
                                                            $codeQuery,
                                                            ['path' => $directoryPath]
                                                        )
                                                    ) }}"
                                                >
                                                    <span class="repo-file-mark">▶</span>

                                                    <span class="repo-file-name">
                                                        {{ $directoryName }}/
                                                    </span>
                                                </a>
                                            </td>

                                            <td class="muted">
                                                Directory
                                            </td>

                                            <td></td>
                                            <td></td>
                                        </tr>
                                    @endforeach

                                    @foreach($historicalFiles as $name => $file)
                                        <tr>
                                            <td class="repo-name-cell">
                                                <a
                                                    class="repo-file-link"
                                                    href="{{ route('repositories.file', [
                                                        $repo->owner->username,
                                                        $repo->slug,
                                                        $file['path']
                                                    ]).'?'.http_build_query($fileVersionQuery) }}"
                                                >
                                                    <span class="repo-file-mark">•</span>

                                                    <span class="repo-file-name">
                                                        {{ $name }}
                                                    </span>
                                                </a>
                                            </td>

                                            <td class="muted">
                                                File
                                            </td>

                                            <td class="repo-hash muted">
                                                {{ substr($file['hash'], 0, 12) }}
                                            </td>

                                            <td></td>
                                        </tr>
                                    @endforeach

                                    @if(
                                        count($historicalDirectories) === 0
                                        && count($historicalFiles) === 0
                                    )
                                        <tr>
                                            <td colspan="4" class="muted">
                                                This historical directory is empty.
                                            </td>
                                        </tr>
                                    @endif

                                </tbody>

                            </table>

                        </div>

                    @else

                    <div class="repo-browser">

                        <table>

                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Last update</th>
                                    <th>Updated by</th>
                                    <th>Date</th>
                                </tr>
                            </thead>

                            <tbody>

                                @foreach($treeRows as $item)

                                    @php
                                        $isDirectory = $item['type'] === 'directory';

                                        $history = $isDirectory
                                            ? ($directoryHistory[$item['path']] ?? null)
                                            : ($fileHistory[$item['path']] ?? null);

                                        $depth = (int) $item['depth'];
                                        $indent = $depth * 22;
                                    @endphp

                                    <tr
                                        class="repo-tree-row"
                                        data-tree-path="{{ $item['path'] }}"
                                        data-tree-parent="{{ $item['parent'] }}"
                                        data-depth="{{ $depth }}"
                                    >

                                        <td class="repo-name-cell">

                                            <div class="repo-tree-name">

                                                <span
                                                    class="repo-tree-indent"
                                                    style="width:{{ $indent }}px"
                                                ></span>

                                                @if($isDirectory)

                                                    <button
                                                        type="button"
                                                        class="repo-dir-toggle"
                                                        aria-expanded="false"
                                                        data-directory="{{ $item['path'] }}"
                                                        onclick="toggleRepositoryDirectory(this)"
                                                    >
                                                        <span class="repo-triangle">▶</span>

                                                        <span class="repo-dir-name">
                                                            {{ $item['name'] }}/
                                                        </span>
                                                    </button>

                                                @else

                                                    <a
                                                        class="repo-file-link"
                                                        href="{{ route('repositories.file', [
                                                            $repo->owner->username,
                                                            $repo->slug,
                                                            $item['path']
                                                        ]).'?'.http_build_query($fileVersionQuery) }}"
                                                    >
                                                        <span class="repo-file-mark">•</span>

                                                        <span class="repo-file-name">
                                                            {{ $item['name'] }}
                                                        </span>
                                                    </a>

                                                @endif

                                            </div>

                                        </td>


                                        <td class="repo-message-cell">
                                            @if($history)
                                                {{ $history['message'] }}
                                            @else
                                                <span class="muted">—</span>
                                            @endif
                                        </td>


                                        <td class="repo-user-cell">
                                            @if($history)
                                                <strong>
                                                    {{ $history['updated_by'] }}
                                                </strong>
                                            @else
                                                <span class="muted">—</span>
                                            @endif
                                        </td>


                                        <td class="repo-date-cell muted">
                                            @if($history && $history['timestamp'])
                                                {{ date('d M Y H:i', $history['timestamp']) }}
                                            @else
                                                —
                                            @endif
                                        </td>

                                    </tr>

                                @endforeach


                                @if(count($treeRows) === 0)
                                    <tr>
                                        <td colspan="4" class="muted">
                                            Repository is empty.
                                        </td>
                                    </tr>
                                @endif

                            </tbody>

                        </table>

                    </div>


                    @endif


                @elseif($activeTab === 'commits')

                    <div class="repo-section-heading">

                        <div>
                            <h2 style="margin:0">
                                Commits
                            </h2>

                            <div class="muted" style="margin-top:4px">
                                History for {{ $branch }}
                            </div>
                        </div>

                        <form method="GET">
                            <input type="hidden" name="tab" value="commits">

                            <select
                                class="input"
                                name="branch"
                                onchange="this.form.submit()"
                            >
                                @foreach($branches as $b)
                                    <option
                                        value="{{ $b }}"
                                        @selected($b === $branch)
                                    >
                                        {{ $b }}
                                    </option>
                                @endforeach
                            </select>
                        </form>

                    </div>


                    @forelse($commits as $commit)

                        @php
                            $push = $pushesByCommit->get($commit['hash']);
                        @endphp

                        <div class="repo-history-row">

                            <div class="repo-history-top">
                                <strong>
                                    {{ $commit['message'] }}
                                </strong>

                                <a
                                    class="btn repo-hash"
                                    href="{{ $repoUrl.'?'.http_build_query([
                                        'branch' => $branch,
                                        'tab' => 'code',
                                        'commit' => $commit['hash'],
                                    ]) }}"
                                >
                                    Browse {{ substr($commit['hash'], 0, 12) }}
                                </a>
                            </div>

                            <div class="repo-history-meta">

                                <span>
                                    <span class="muted">Author</span>
                                    <strong>
                                        {{ $commit['author'] ?? 'Unknown' }}
                                    </strong>
                                </span>

                                @if(isset($commit['timestamp']))
                                    <span>
                                        <span class="muted">Committed</span>
                                        <strong>
                                            {{ date('d M Y H:i', $commit['timestamp']) }}
                                        </strong>
                                    </span>
                                @endif

                                @if($push)
                                    <span>
                                        <span class="muted">Pushed by</span>
                                        <strong>
                                            {{ $push->user?->username ?? 'Unknown' }}
                                        </strong>
                                    </span>

                                    <span>
                                        <span class="muted">Pushed</span>
                                        <strong>
                                            {{ $push->created_at->format('d M Y H:i') }}
                                        </strong>
                                    </span>
                                @endif

                            </div>

                        </div>

                    @empty

                        <p class="muted">
                            No commits yet.
                        </p>

                    @endforelse


                @else

                    <div class="repo-section-heading">
                        <div>
                            <h2 style="margin:0">
                                Tags / Releases
                            </h2>

                            <div class="muted" style="margin-top:4px">
                                {{ $tags->count() }}
                                {{ $tags->count() === 1 ? 'tag' : 'tags' }}
                            </div>
                        </div>
                    </div>


                    @forelse($tags as $tag)

                        <div class="repo-history-row">

                            <div class="repo-history-top">
                                <strong style="font-size:16px">
                                    {{ $tag->name }}
                                </strong>

                                <a
                                    class="btn repo-hash"
                                    href="{{ $repoUrl.'?'.http_build_query([
                                        'branch' => $branch,
                                        'tab' => 'code',
                                        'tag' => $tag->name,
                                    ]) }}"
                                >
                                    Browse {{ substr($tag->commit_hash, 0, 12) }}
                                </a>
                            </div>

                            <div class="repo-history-meta">

                                <span>
                                    <span class="muted">Tagged by</span>
                                    <strong>
                                        {{ $tag->user?->username ?? 'Unknown' }}
                                    </strong>
                                </span>

                                <span>
                                    <span class="muted">Tagged</span>
                                    <strong>
                                        {{ $tag->created_at->format('d M Y H:i') }}
                                    </strong>
                                </span>

                            </div>

                        </div>

                    @empty

                        <p class="muted">
                            No tags have been pushed yet.
                        </p>

                    @endforelse

                @endif

            </div>

        </div>

    </div>


    <script>
        function repositoryTreeRows() {
            return Array.from(
                document.querySelectorAll('.repo-tree-row')
            );
        }

        function repositoryDirectChildren(path) {
            return repositoryTreeRows().filter(function (row) {
                return row.dataset.treeParent === path;
            });
        }

        function collapseRepositoryDirectory(path) {
            repositoryDirectChildren(path).forEach(function (row) {
                row.style.display = 'none';

                const childPath = row.dataset.treePath;
                const toggle = row.querySelector('.repo-dir-toggle');

                if (toggle) {
                    toggle.setAttribute('aria-expanded', 'false');
                }

                collapseRepositoryDirectory(childPath);
            });
        }

        function toggleRepositoryDirectory(button) {
            const path = button.dataset.directory;
            const expanded =
                button.getAttribute('aria-expanded') === 'true';

            if (expanded) {
                button.setAttribute('aria-expanded', 'false');
                collapseRepositoryDirectory(path);
                return;
            }

            button.setAttribute('aria-expanded', 'true');

            repositoryDirectChildren(path).forEach(function (row) {
                row.style.display = 'table-row';
            });
        }

        async function copyGdrCloneCommand() {
            const command = @json($cloneCommand);
            const button = document.getElementById('repo-copy-button');

            try {
                await navigator.clipboard.writeText(command);

                const oldText = button.textContent;
                button.textContent = 'Copied';

                setTimeout(function () {
                    button.textContent = oldText;
                }, 1200);
            } catch (error) {
                window.prompt('Copy GDR clone command:', command);
            }
        }
    </script>

@endsection
