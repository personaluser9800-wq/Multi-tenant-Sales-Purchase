@extends('layouts.app')

@section('content')
    <div class="app-page space-y-6">
        <div class="app-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="app-page-header flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="app-panel-kicker">Employee</p>
                    <h1 class="app-page-title text-2xl font-semibold text-gray-900">{{ $employee->party?->name ?? '-' }}</h1>
                    <p class="app-page-subtitle mt-1 text-sm text-gray-500">Phone: {{ $employee->party?->phone ?? '-' }}</p>
                    <p class="text-sm text-gray-500">Address: {{ $employee->party?->address ?? '-' }}</p>
                </div>
                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center">
                    <a href="{{ route('employees.edit', ['employee' => $employee, 'return_url' => request('return_url', request()->fullUrl())]) }}" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Edit</a>
                    <a href="{{ request('return_url', route('employees.index')) }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Back</a>
                </div>
            </div>

            <div class="app-stats-grid mt-6 grid gap-4 sm:grid-cols-2">
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <p class="app-stat-label text-sm text-gray-500">Employee Name</p>
                    <p class="app-stat-value mt-2 text-lg font-semibold text-gray-900">{{ $employee->party?->name }}</p>
                </div>
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <p class="app-stat-label text-sm text-gray-500">Phone</p>
                    <p class="app-stat-value mt-2 text-lg font-semibold text-gray-900">{{ $employee->party?->phone ?? '-' }}</p>
                </div>
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <p class="app-stat-label text-sm text-gray-500">Address</p>
                    <p class="app-stat-value mt-2 text-base font-semibold text-gray-900">{{ $employee->party?->address ?? '-' }}</p>
                </div>
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <p class="app-stat-label text-sm text-gray-500">Base Salary</p>
                    <p class="app-stat-value mt-2 font-mono text-lg font-semibold text-gray-900">{{ number_format((float) $employee->salary, 2) }}</p>
                </div>
            </div>
        </div>
    </div>
@endsection
