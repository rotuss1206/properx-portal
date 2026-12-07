{{-- An icon of the shared sprite (public/portal/img/icons.svg, the "join-" symbols), drawn in the text colour. --}}
@props(['name', 'size' => null])
<svg {{ $attributes->class(['icon', 'icon-'.$size => $size]) }} aria-hidden="true" focusable="false"><use href="{{ asset('portal/img/icons.svg') }}#join-{{ $name }}"></use></svg>
