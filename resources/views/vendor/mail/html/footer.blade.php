<tr>
<td>
<table class="footer" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center">
{{ Illuminate\Mail\Markdown::parse($slot) }}
<p style="margin: 6px 0 0;">
{{ __('This is an automated message. Please do not reply directly to this email.') }}
</p>
@if (\Illuminate\Support\Facades\Route::has('contact-us'))
<p style="margin: 4px 0 0;">
<a href="{{ url('/contact-us') }}">{{ __('Contact us') }}</a>
</p>
@endif
</td>
</tr>
</table>
</td>
</tr>
