@extends('layouts/blankLayout')

@section('title', 'Forgot Password - Pages')

@section('page-style')
@vite([
  'resources/assets/vendor/scss/pages/page-auth.scss'
])
@endsection

@section('content')
<div class="position-relative">
  <div class="authentication-wrapper authentication-basic container-p-y">
    <div class="authentication-inner py-6 mx-4">

      <!-- Forgot Password -->
      <div class="card p-7">
        <div class="app-brand justify-content-center mt-5">
          <a href="{{url('/')}}" class="app-brand-link gap-3">
            <span class="app-brand-logo demo">@include('_partials.macros', ['height' => 34])</span>
            <span class="app-brand-text demo text-heading fw-semibold">{{ config('variables.appName') }}</span>
          </a>
        </div>
        <div class="card-body mt-1">
          <h4 class="mb-2">Lupa Password?</h4>
          <p class="mb-4 text-muted">
            Demi keamanan akun, reset password mandiri tidak tersedia secara langsung.
            Silakan hubungi <strong>Administrator (ADM)</strong> / tim IT untuk melakukan reset password akun Anda.
          </p>
          <div class="text-center">
            <a href="{{ route('login') }}" class="btn btn-primary d-grid w-100">
              Kembali ke Halaman Login
            </a>
          </div>
        </div>
      </div>
      <!-- /Forgot Password -->
      <img src="{{asset('assets/img/illustrations/tree-3.png')}}" alt="auth-tree" class="authentication-image-object-left d-none d-lg-block">
      <img src="{{asset('assets/img/illustrations/auth-basic-mask-light.png')}}" class="authentication-image d-none d-lg-block" height="172" alt="triangle-bg">
      <img src="{{asset('assets/img/illustrations/tree.png')}}" alt="auth-tree" class="authentication-image-object-right d-none d-lg-block">
    </div>
  </div>
</div>
@endsection
