@extends('layouts.app')
@section('title', 'Import Pengguna')

@push('styles')
    <style>
        .user-import-hero {
            position: relative;
            min-height: 108px;
            overflow: hidden;
            border: 1px solid #dbe6f2;
            border-radius: 13px;
            background: #eaf2fb;
        }
        .user-import-hero::before {
            position: absolute;
            inset: 0;
            background: linear-gradient(90deg, rgba(255,255,255,.98) 0%, rgba(255,255,255,.94) 42%, rgba(255,255,255,.15) 100%), url('{{ asset('assets/images/showroom-tag.png') }}') center 52% / cover;
            content: '';
        }
        .user-import-hero::after {
            position: absolute;
            right: 0;
            bottom: 0;
            width: 7px;
            height: 100%;
            background: #bd102b;
            content: '';
        }
        .user-import-hero-content { position: relative; z-index: 1; padding: 17px 20px; }
        @media (max-width: 480px) {
            .user-import-hero-content { padding: 15px; }
        }
    </style>
@endpush

@section('content')
    <div class="content-shell space-y-3">
        <section class="user-import-hero shadow-sm">
            <div class="user-import-hero-content">
                <p class="mb-0.5 text-[9px] font-bold uppercase tracking-[.15em] text-rose-700">Manajemen Pengguna</p>
                <h1 class="text-xl font-bold tracking-tight text-slate-800">Import Pengguna</h1>
                <p class="mt-1 max-w-lg text-[10px] leading-relaxed text-slate-600">
                    Tambahkan beberapa akun sekaligus menggunakan template Excel sesuai kolom tabel pengguna.
                </p>
            </div>
        </section>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center gap-3 px-4 py-3 sm:px-5">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-cyan-50 text-cyan-700">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L7 9m5-5 5 5M4 16v4h16v-4"/></svg>
                </span>
                <h2 class="shrink-0 text-xs font-bold text-slate-800">Unggah file XLSX</h2>
                <span class="h-px flex-1 bg-cyan-100"></span>
            </div>

            <div class="px-4 pb-4 sm:px-5 sm:pb-5">
                <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-[10px] leading-relaxed text-amber-900">
                    Import hanya menambahkan pengguna baru. Jika ada data tidak valid atau username/email sudah digunakan, seluruh file ditolak dan tidak ada pengguna yang ditambahkan. Password pada file akan diproses menjadi hash; file berisi password teks biasa, jadi simpan dan hapus dengan aman.
                </div>

                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="text-[10px] font-semibold text-slate-800">Unduh template sebelum mengisi data</p>
                        <p class="mt-0.5 text-[9px] text-slate-500">Format XLSX, maksimal 5 MB. Semua kolom harus tetap ada sesuai urutan template.</p>
                    </div>
                    <a href="{{ route('admin.users.import.template') }}" class="inline-flex min-h-9 items-center gap-2 rounded-md border border-slate-300 bg-white px-3 text-[10px] font-semibold text-slate-700 transition hover:bg-slate-50">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0 5-5m-5 5-5-5M4 16v4h16v-4"/></svg>
                        Unduh Template
                    </a>
                </div>

                <form method="POST" action="{{ route('admin.users.import.store') }}" enctype="multipart/form-data">
                    @csrf
                    <label for="file" class="mb-1 block text-[10px] font-semibold text-slate-700">File pengguna (.xlsx) <span class="text-rose-600">*</span></label>
                    <input id="file" type="file" name="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required class="block w-full rounded-md border border-slate-300 bg-white text-[10px] text-slate-700 file:mr-3 file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-[10px] file:font-semibold file:text-slate-700">
                    @error('file')<p class="mt-1 text-[10px] text-red-600">{{ $message }}</p>@enderror

                    <div class="mt-4 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <a href="{{ route('admin.users.index') }}" class="inline-flex min-h-9 items-center justify-center gap-2 rounded-md border border-slate-300 bg-white px-4 text-[10px] font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">
                            Kembali
                        </a>
                        <button type="submit" class="inline-flex min-h-9 items-center justify-center gap-2 rounded-md bg-rose-700 px-4 text-[10px] font-semibold text-white shadow-sm transition hover:bg-rose-800 focus:outline-none focus:ring-2 focus:ring-rose-300">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L7 9m5-5 5 5M4 16v4h16v-4"/></svg>
                            Import Pengguna
                        </button>
                    </div>
                </form>
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <h2 class="text-xs font-bold text-slate-800">Kolom dan referensi ID</h2>
            <p class="mt-1 text-[9px] leading-relaxed text-slate-500">Nilai <code>role_id</code>, <code>division_id</code>, dan <code>branch_id</code> menggunakan ID dari database. Kosongkan division atau branch jika tidak digunakan.</p>
            <div class="mt-3 grid gap-4 lg:grid-cols-3">
                <div>
                    <h3 class="mb-1 text-[9px] font-bold uppercase tracking-wide text-slate-500">Role</h3>
                    <ul class="space-y-1 text-[9px] text-slate-700">
                        @foreach($roles as $role)
                            <li><span class="font-semibold">{{ $role->id }}</span> — {{ $role->label }}</li>
                        @endforeach
                    </ul>
                </div>
                <div>
                    <h3 class="mb-1 text-[9px] font-bold uppercase tracking-wide text-slate-500">Divisi</h3>
                    <ul class="space-y-1 text-[9px] text-slate-700">
                        @foreach($divisions as $division)
                            <li><span class="font-semibold">{{ $division->id }}</span> — {{ $division->name }}</li>
                        @endforeach
                    </ul>
                </div>
                <div>
                    <h3 class="mb-1 text-[9px] font-bold uppercase tracking-wide text-slate-500">Cabang</h3>
                    <ul class="space-y-1 text-[9px] text-slate-700">
                        @foreach($branches as $branch)
                            <li><span class="font-semibold">{{ $branch->id }}</span> — {{ $branch->name }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
            <p class="mt-3 text-[9px] text-slate-500">Kolom template: name, username, email, password, role_id, division_id, branch_id, office_type, jabatan, is_active. Lokasi: <code>head_office</code> atau <code>branch</code>; status: 1/0 atau aktif/nonaktif.</p>
        </section>
    </div>
@endsection
