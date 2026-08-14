@extends('layout',['title'=>'GDR'])
@section('content')<div class="card"><h1>Global Data Repository</h1><p class="muted">A custom distributed version-control platform with its own GDR repository format and CLI.</p><p><a class="btn" href="{{ route('register') }}">Create account</a> <a class="btn secondary" href="{{ route('login') }}">Login</a></p></div>@endsection
