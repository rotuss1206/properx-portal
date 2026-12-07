{{--
    The six steps: green with a tick when done (a button back to that screen), navy when current, light
    to do. Below 768 px: "Step N of 6 · Name" over one bar filled to the current step (design 10:705).
--}}
@props(['steps', 'step'])
@php($names = array_replace($steps, [6 => 'Review and pay']))
<nav class="jv2-progress" aria-label="Enrollment progress">
    <ol>
        @foreach ($names as $number => $name)
            @php($state = $number === $step ? 'current' : ($number < $step ? 'done' : 'todo'))
            <li class="is-{{ $state }}">
                @if ($state === 'done')
                    <button type="button" class="jv2-step" wire:click="goTo({{ $number }})">
                        <span class="jv2-step-label"><x-join-v2.icon name="check" size="16" /><span class="jv2-step-name">{{ $name }}</span></span>
                        <span class="sr-only"> (completed, go back to this step)</span>
                    </button>
                @else
                    <div class="jv2-step" @if ($state === 'current') aria-current="step" @endif>
                        <span class="jv2-step-label"><span>{{ $number }}</span><span class="jv2-step-name">{{ $name }}</span></span>
                    </div>
                @endif
            </li>
        @endforeach
    </ol>
    <p class="jv2-progress-count">Step {{ $step }} of {{ count($names) }} · {{ $names[$step] }}</p>
    <span class="jv2-progress-track" aria-hidden="true"><span class="jv2-progress-fill is-step-{{ $step }}"></span></span>
</nav>
