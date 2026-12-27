@props(['nama', 'label'])
<div class="isian {{ $errors->has($nama) ? 'isian-galat' : '' }}"><label for="{{ $nama }}">{{ $label }}</label>
    <input id="{{ $nama }}" name="{{ $nama }}" value="{{ old($nama) }}" {{ $attributes }} @error($nama) aria-invalid="true" aria-describedby="{{ $nama }}-galat" @enderror>
    @error($nama)<p class="galat" id="{{ $nama }}-galat">{{ $message }}</p>@enderror</div>
