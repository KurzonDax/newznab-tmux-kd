{{-- CAPTCHA (reCAPTCHA or Turnstile) block on the sign-in and registration forms. --}}
@if(\App\Support\CaptchaHelper::isEnabled())
    <div>
        {!! \App\Support\CaptchaHelper::display() !!}
    </div>
    @error(\App\Support\CaptchaHelper::getResponseFieldName())
        <p class="mt-2 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
    @enderror
@endif
