<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">

    <meta
            name="viewport"
            content="width=device-width,initial-scale=1"
    >

    <title>
        {{ $title ?? 'GDR' }}
    </title>

    <style>
        :root {
            font-family: Inter, ui-sans-serif, system-ui, sans-serif;
            color: #18212f;
            background: #f5f7fa;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
        }

        a {
            color: #0b63ce;
            text-decoration: none;
        }

        a:hover {
            text-decoration: underline;
        }

        .nav {
            background: #111827;
            color: #fff;
            padding: 14px 24px;
            display: flex;
            gap: 18px;
            align-items: center;
            flex-wrap: wrap;
        }

        .nav a {
            color: #fff;
        }

        .brand {
            font-weight: 800;
            font-size: 20px;
            margin-right: auto;
        }

        .nav-user {
            color: #d0d5dd;
            font-size: 14px;
        }

        .wrap {
            max-width: 1100px;
            margin: 32px auto;
            padding: 0 20px;
        }

        .card {
            background: #fff;
            border: 1px solid #dbe1e8;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 18px;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(
                auto-fit,
                minmax(260px, 1fr)
            );
            gap: 16px;
        }

        .btn {
            display: inline-block;
            border: 0;
            border-radius: 8px;
            padding: 10px 14px;
            background: #0b63ce;
            color: #fff;
            cursor: pointer;
            font-weight: 650;
        }

        .btn.danger {
            background: #b42318;
        }

        .btn.secondary {
            background: #475467;
        }

        .input {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #c8d0da;
            border-radius: 8px;
            margin-top: 6px;
        }

        .label {
            font-weight: 650;
            display: block;
            margin: 14px 0 5px;
        }

        .muted {
            color: #667085;
        }

        .error {
            color: #b42318;
        }

        .flash {
            padding: 12px;
            border-radius: 8px;
            background: #ecfdf3;
            border: 1px solid #abefc6;
            margin-bottom: 16px;
        }

        .repo {
            padding: 16px 0;
            border-bottom: 1px solid #e5e7eb;
        }

        .repo:last-child {
            border: 0;
        }

        .pill {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 999px;
            background: #eef2f6;
            font-size: 12px;
        }

        .code {
            font-family:
                    ui-monospace,
                    SFMono-Regular,
                    Consolas,
                    monospace;

            background: #0f172a;
            color: #e5e7eb;
            border-radius: 10px;
            padding: 16px;
            white-space: pre-wrap;
            overflow: auto;
        }

        .file-list {
            width: 100%;
            border-collapse: collapse;
        }

        .file-list td,
        .file-list th {
            padding: 9px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
        }

        .topline {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .spacer {
            margin-left: auto;
        }

        form.inline {
            display: inline;
        }
    </style>

</head>

<body>

<nav class="nav">

    <a
            class="brand"
            href="/"
    >
        GDR
    </a>

    @auth

        <a href="{{ route('dashboard') }}">
            Dashboard
        </a>

        <a href="{{ route('repositories.index') }}">
            Repositories
        </a>

        {{--
            Every GDR account can create API tokens.

            Repository permissions determine what that
            authenticated user can actually do.
        --}}
        <a href="{{ route('tokens.index') }}">
            API Tokens
        </a>



        <span class="nav-user">
            {{ auth()->user()->username }}
        </span>

        <form
                class="inline"
                method="POST"
                action="{{ route('logout') }}"
        >
            @csrf

            <button class="btn secondary">
                Logout
            </button>
        </form>

    @else

        <a href="{{ route('login') }}">
            Login
        </a>

        <a href="{{ route('register') }}">
            Register
        </a>

    @endauth

</nav>


<main class="wrap">

    @if(session('status'))

        <div class="flash">
            {{ session('status') }}
        </div>

    @endif

    {{ $slot ?? '' }}

    @yield('content')

</main>

</body>

</html>