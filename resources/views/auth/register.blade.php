@extends('layout')
@section('title','Join Veyora Market')
@section('content')
<section class="auth-layout"><div class="auth-story"><a href="{{ route('home') }}" class="auth-brand"><img src="{{ asset('images/veyora-market-logo.png') }}" alt="Veyora Market"></a><p class="eyebrow">A NEW WAY TO DISCOVER</p><h1>Open the door<br>to <em>more finds.</em></h1><p>Create your Veyora account to discover products, keep track of your orders and make your next find count.</p><div class="auth-story-line"><span>LOCAL FINDS</span><i></i><span>GLOBAL FINDS</span></div></div><div class="auth-panel"><div class="auth-form-head"><span class="auth-symbol">✳</span><p class="eyebrow">JOIN THE MARKETPLACE</p><h2>Create your account.</h2><p>It starts with a few details.</p></div><form method="POST" action="{{ route('register.store') }}" class="auth-form">@csrf
<label for="full_name">Full name</label><input id="full_name" name="full_name" value="{{ old('full_name') }}" required autocomplete="name" placeholder="Your full name">
<label for="email">Email address</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email" placeholder="you@example.com">
<label for="password">Create password</label><input id="password" type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="At least 8 characters">
<label for="password_confirmation">Confirm password</label><input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" placeholder="Enter it once more">
<button type="submit">Create my account <span>↗</span></button></form><p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Sign in ↗</a></p></div></section>
@endsection
