{{--
    A list screen's sort menu. $sorts maps each sort's URL value to its label, $current is the current sort's URL
    value as a plain string, $label the select's aria-label, and $part its optional data-part (none when null).
--}}
@php($part ??= null)
<label class="tv-sort">
    <select aria-label="{{ $label }}"@if($part !== null) data-part="{{ $part }}"@endif x-on:change="changeSort">
        @foreach($sorts as $value => $text)
            <option value="{{ $value }}" @selected($current === $value)>{{ $text }}</option>
        @endforeach
    </select>
    <i class="fas fa-chevron-down" aria-hidden="true"></i>
</label>
