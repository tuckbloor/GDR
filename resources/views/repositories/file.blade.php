@extends('layout',['title'=>$path])
@section('content')<div class="card"><div class="topline"><h1 style="margin:0">{{ $path }}</h1><a class="spacer" href="{{ route('repositories.show',[$repo->owner->username,$repo->slug]) }}?branch={{ urlencode($branch) }}">Back to repository</a></div></div><pre class="code">{{ $content }}</pre>@endsection
