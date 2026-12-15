@extends('layouts.app')
@section('title', 'Privacy policy')
@section('content')
<div class="card">
<h1>{{ __('Privacy policy') }}</h1>
<p class="error">{{ __('Placeholder: replace with your company\'s reviewed policy before going live. Meta App Review requires a public privacy policy URL.') }}</p>
<p>{{ config('app.name') }} {{ __('stores contact details and WhatsApp message history on behalf of the businesses that use it. Each business controls its own data and can delete a client together with all their messages and files at any time.') }}</p>
<p>{{ __('To request deletion of your data, reply STOP to the business on WhatsApp to stop messages, and contact the business to delete your record.') }}</p>
</div>
@endsection
