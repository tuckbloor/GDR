@extends('layout', ['title' => 'Repositories'])

@section('content')

    <div class="card">

        <div class="topline">
            <h1>Repositories</h1>

            <a
                    class="btn spacer"
                    href="{{ route('repositories.create') }}"
            >
                New repository
            </a>
        </div>

        @forelse($repos as $repo)

            @php
                if ($repo->owner_id === auth()->id()) {
                    $access = 'Owner';
                } else {
                    $member = $repo->members->firstWhere('id', auth()->id());

                    $access = $member
                        ? ucfirst($member->pivot->role)
                        : 'Read';
                }
            @endphp

            <div class="repo">

                <div class="topline">

                    <h3 style="margin:0">
                        <a
                                href="{{ route('repositories.show', [
                            $repo->owner->username,
                            $repo->slug
                        ]) }}"
                        >
                            {{ $repo->owner->username }}/{{ $repo->name }}
                        </a>
                    </h3>

                    <span class="pill">
                    {{ $repo->visibility }}
                </span>

                    <span class="pill">
                    {{ $access }}
                </span>

                </div>

                <div class="muted">
                    {{ $repo->description ?: 'No description' }}
                </div>

            </div>

        @empty

            <p class="muted">
                No repositories yet.
            </p>

        @endforelse

    </div>

@endsection