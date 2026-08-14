@extends('layout', [
    'title' => $repo->owner->username.'/'.$repo->name.' Settings'
])

@section('content')

    <div class="card">

        <div class="topline">

            <div>
                <h1 style="margin:0">
                    {{ $repo->owner->username }}/{{ $repo->name }}
                </h1>

                <p class="muted" style="margin-bottom:0">
                    Repository access and collaborators
                </p>
            </div>

            <a
                    class="btn secondary spacer"
                    href="{{ route('repositories.show', [
                $repo->owner->username,
                $repo->slug
            ]) }}"
            >
                Back to repository
            </a>

        </div>

    </div>


    @if(session('status'))

        <div class="flash">
            {{ session('status') }}
        </div>

    @endif


    @if($errors->any())

        <div class="card">

            <strong class="error">
                Please correct the following:
            </strong>

            <ul>
                @foreach($errors->all() as $error)
                    <li class="error">
                        {{ $error }}
                    </li>
                @endforeach
            </ul>

        </div>

    @endif


    <div class="card">

        <h2>Permission levels</h2>

        <div class="grid">

            <div class="repo">

                <strong>
                    Read
                </strong>

                <p class="muted">
                    Can view, clone and pull this repository.
                </p>

                <div>
                    ✓ View repository
                </div>

                <div>
                    ✓ Clone and pull
                </div>

                <div>
                    ✕ Push changes
                </div>

                <div>
                    ✕ Manage collaborators
                </div>

            </div>


            <div class="repo">

                <strong>
                    Write
                </strong>

                <p class="muted">
                    Developer access to the repository.
                </p>

                <div>
                    ✓ View, clone and pull
                </div>

                <div>
                    ✓ Push commits and branches
                </div>

                <div>
                    ✓ Delete non-default branches
                </div>

                <div>
                    ✕ Manage collaborators
                </div>

            </div>


            <div class="repo">

                <strong>
                    Admin
                </strong>

                <p class="muted">
                    Repository management access.
                </p>

                <div>
                    ✓ Everything in Write
                </div>

                <div>
                    ✓ Open repository settings
                </div>

                <div>
                    ✓ Add and remove collaborators
                </div>

                <div>
                    ✓ Change collaborator permissions
                </div>

                <div>
                    ✕ Delete repository
                </div>

            </div>


            <div class="repo">

                <strong>
                    Owner
                </strong>

                <p class="muted">
                    Full control of the repository.
                </p>

                <div>
                    ✓ Everything in Admin
                </div>

                <div>
                    ✓ Delete repository
                </div>

                <div>
                    ✓ Permanent repository owner
                </div>

            </div>

        </div>

    </div>


    <div class="card">

        <h2>Repository owner</h2>

        <div class="repo">

            <div class="topline">

                <div>

                    <strong>
                        {{ $repo->owner->username }}
                    </strong>

                    <div class="muted">
                        Repository owner
                    </div>

                </div>

                <span class="pill spacer">
                Owner
            </span>

            </div>

        </div>

    </div>


    <div class="card">

        <h2>Add collaborator</h2>

        <p class="muted">
            Add another GDR user to this repository.
            You can change their permission later.
        </p>

        <form
                method="POST"
                action="{{ route('repositories.collaborators.store', [
            $repo->owner->username,
            $repo->slug
        ]) }}"
        >

            @csrf

            <div
                    style="
                display:flex;
                gap:12px;
                align-items:end;
                flex-wrap:wrap;
            "
            >

                <div style="flex:1; min-width:220px;">

                    <label
                            class="label"
                            for="username"
                    >
                        Username
                    </label>

                    <input
                            id="username"
                            class="input"
                            type="text"
                            name="username"
                            value="{{ old('username') }}"
                            placeholder="GDR username"
                            required
                    >

                </div>


                <div style="min-width:180px;">

                    <label
                            class="label"
                            for="role"
                    >
                        Permission
                    </label>

                    <select
                            id="role"
                            class="input"
                            name="role"
                            required
                    >

                        <option
                                value="read"
                                @selected(old('role') === 'read')
                        >
                            Read
                        </option>

                        <option
                                value="write"
                                @selected(old('role', 'write') === 'write')
                        >
                            Write
                        </option>

                        <option
                                value="admin"
                                @selected(old('role') === 'admin')
                        >
                            Admin
                        </option>

                    </select>

                </div>


                <button
                        type="submit"
                        class="btn"
                >
                    Add collaborator
                </button>

            </div>

        </form>

    </div>


    <div class="card">

        <h2>Current collaborators</h2>

        @forelse($repo->members as $member)

            <div class="repo">

                <div class="topline">

                    <div style="min-width:180px;">

                        <strong>
                            {{ $member->username }}
                        </strong>

                        <div class="muted">
                            Current permission:
                            {{ ucfirst($member->pivot->role) }}
                        </div>

                    </div>


                    <form
                            method="POST"
                            action="{{ route('repositories.collaborators.store', [
                        $repo->owner->username,
                        $repo->slug
                    ]) }}"
                            style="
                        display:flex;
                        gap:8px;
                        align-items:end;
                        flex-wrap:wrap;
                        margin-left:auto;
                    "
                    >

                        @csrf

                        <input
                                type="hidden"
                                name="username"
                                value="{{ $member->username }}"
                        >

                        <div>

                            <label
                                    class="label"
                                    for="role-{{ $member->id }}"
                                    style="margin-top:0;"
                            >
                                Permission
                            </label>

                            <select
                                    id="role-{{ $member->id }}"
                                    class="input"
                                    name="role"
                                    style="
                                min-width:140px;
                                margin-top:0;
                            "
                            >

                                <option
                                        value="read"
                                        @selected($member->pivot->role === 'read')
                                >
                                    Read
                                </option>

                                <option
                                        value="write"
                                        @selected($member->pivot->role === 'write')
                                >
                                    Write
                                </option>

                                <option
                                        value="admin"
                                        @selected($member->pivot->role === 'admin')
                                >
                                    Admin
                                </option>

                            </select>

                        </div>

                        <button
                                type="submit"
                                class="btn"
                        >
                            Update
                        </button>

                    </form>


                    <form
                            method="POST"
                            action="{{ route('repositories.collaborators.destroy', [
                        $repo->owner->username,
                        $repo->slug,
                        $member->id
                    ]) }}"
                            onsubmit="return confirm('Remove {{ $member->username }} from this repository?')"
                    >

                        @csrf
                        @method('DELETE')

                        <button
                                type="submit"
                                class="btn danger"
                        >
                            Remove
                        </button>

                    </form>

                </div>

            </div>

        @empty

            <p class="muted">
                No collaborators have been added yet.
            </p>

        @endforelse

    </div>


    <div class="card">

        <h2>API access</h2>

        <p class="muted">
            Each GDR user creates their own API token.
            Repository permissions determine what that user can do with the token.
        </p>

        <a
                class="btn secondary"
                href="{{ route('tokens.index') }}"
        >
            Manage my API tokens
        </a>

    </div>

@endsection