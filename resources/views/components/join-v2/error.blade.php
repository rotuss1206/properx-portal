@props(['name'])
@error($name)
    <p class="jv2-error" id="{{ str_replace('.', '-', $name) }}-error"><x-join-v2.icon name="alert" size="16" />{{ $message }}</p>
@enderror
