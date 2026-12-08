@extends('layouts.admin')
@section('title', 'Create Employee Task')
@section('content')
<div class="max-w-4xl mx-auto space-y-5">
    <div><a href="{{ route('admin.task-management.index') }}" class="text-xs font-bold text-indigo-600">← Task Management</a><h1 class="text-2xl font-extrabold text-slate-900 mt-2">Create task</h1><p class="text-xs text-slate-500 mt-1">Create one task and assign it to one or more employees.</p></div>
    <form method="POST" action="{{ route('admin.task-management.store') }}">@csrf @include('admin.tasks._form')</form>
</div>
@endsection
