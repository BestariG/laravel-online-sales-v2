@extends('layouts.app')

@section('title', 'Daftar')

@section('content')
<div class="auth-wrap">
    <h1>Daftar Akun</h1>
    <p class="muted">Buat akun pelanggan baru untuk menyimpan keranjang dan melacak pesanan.</p>

    <form method="POST" action="{{ route('register.store') }}" class="card form-grid">
        @csrf
        <label>
            Nama Lengkap
            <input type="text" name="name" value="{{ old('name') }}" required autofocus>
        </label>

        <label>
            Email
            <input type="email" name="email" value="{{ old('email') }}" required>
        </label>

        <label>
            Password
            <input type="password" name="password" required>
        </label>

        <label>
            Konfirmasi Password
            <input type="password" name="password_confirmation" required>
        </label>

        <button type="submit" class="btn">Daftar</button>
    </form>

    <p class="muted">Sudah punya akun? <a href="{{ route('login') }}">Masuk di sini</a></p>
</div>
@endsection