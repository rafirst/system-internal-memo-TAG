@extends('layouts.app')
@section('title', 'Detail Pengguna')

@section('content')
    <div class="content-shell space-y-3">
        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <p class="text-[9px] font-bold uppercase tracking-[.15em] text-rose-700">Manajemen Pengguna</p>
            <div class="mt-1 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-bold tracking-tight text-slate-800">Detail Pengguna</h1>
                    <p class="mt-1 text-[10px] text-slate-500">Informasi akun {{ $user->name }}.</p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('admin.users.index') }}" class="inline-flex min-h-9 items-center rounded-md border border-slate-300 bg-white px-3 text-[10px] font-semibold text-slate-700 transition hover:bg-slate-50">
                        Kembali
                    </a>
                    <a href="{{ route('admin.users.edit', $user) }}" class="inline-flex min-h-9 items-center rounded-md bg-rose-700 px-3 text-[10px] font-semibold text-white transition hover:bg-rose-800">
                        Edit Pengguna
                    </a>
                </div>
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <p class="text-[9px] font-semibold uppercase tracking-wide text-slate-500">Nama</p>
                    <p class="mt-1 text-xs font-semibold text-slate-800">{{ $user->name }}</p>
                </div>
                <div>
                    <p class="text-[9px] font-semibold uppercase tracking-wide text-slate-500">Username</p>
                    <p class="mt-1 text-xs text-slate-700">{{ $user->username }}</p>
                </div>
                <div>
                    <p class="text-[9px] font-semibold uppercase tracking-wide text-slate-500">Email</p>
                    <p class="mt-1 break-all text-xs text-slate-700">{{ $user->email }}</p>
                </div>
                <div>
                    <p class="text-[9px] font-semibold uppercase tracking-wide text-slate-500">Role</p>
                    <p class="mt-1 text-xs text-slate-700">{{ $user->role?->label ?? '—' }}</p>
                </div>
                <div>
                    <p class="text-[9px] font-semibold uppercase tracking-wide text-slate-500">Divisi</p>
                    <p class="mt-1 text-xs text-slate-700">{{ $user->division?->name ?? '—' }}</p>
                </div>
                <div>
                    <p class="text-[9px] font-semibold uppercase tracking-wide text-slate-500">Jabatan</p>
                    <p class="mt-1 text-xs text-slate-700">{{ $user->jabatan ?: '—' }}</p>
                </div>
                <div>
                    <p class="text-[9px] font-semibold uppercase tracking-wide text-slate-500">Cabang</p>
                    <p class="mt-1 text-xs text-slate-700">{{ $user->branch?->name ?? '—' }}</p>
                </div>
                <div>
                    <p class="text-[9px] font-semibold uppercase tracking-wide text-slate-500">Lokasi User</p>
                    <p class="mt-1 text-xs text-slate-700">{{ $user->office_type === 'branch' ? 'Cabang' : 'Head Office' }}</p>
                </div>
                <div>
                    <p class="text-[9px] font-semibold uppercase tracking-wide text-slate-500">Status</p>
                    <p class="mt-1 text-xs font-semibold {{ $user->is_active ? 'text-emerald-700' : 'text-slate-500' }}">
                        {{ $user->is_active ? 'Aktif' : 'Nonaktif' }}
                    </p>
                </div>
            </div>
        </section>
    </div>
@endsection
