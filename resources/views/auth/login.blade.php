@extends('layouts.app')

@section('title', 'Masuk')

@section('content')
<div class="auth-wrap">
    <h1>Masuk</h1>
    <p class="muted">Masuk untuk mengelola katalog sebagai admin atau melanjutkan pesanan sebagai pelanggan.</p>

    <form method="POST" action="{{ route('login.store') }}" class="card form-grid">
        @csrf
        <label>
            Email
            <input type="email" name="email" value="{{ old('email') }}" required autofocus>
        </label>

        <label>
            Password
            <input type="password" name="password" required>
        </label>

        <button type="submit" class="btn">Masuk</button>
    </form>

    <p class="muted">Belum punya akun? <a href="{{ route('register') }}">Daftar sekarang</a></p>
</div>
@endsection