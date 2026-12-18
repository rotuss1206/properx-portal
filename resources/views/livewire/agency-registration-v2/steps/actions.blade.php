{{--
    Continue (the form's submit, Wizard::next) and "← Back". $continue: the button's words.
    No wire:loading.attr on a submit button inside its wire:submit form: Livewire disables it itself while it
    submits. With both, a request that fails leaves the button disabled for good.
--}}
<div class="jv2-actions">
    <button type="submit" class="jv2-btn jv2-btn-primary jv2-btn-lg" wire:key="continue-{{ $step }}">{{ $continue ?? 'Continue' }}</button>
    @if ($step > 1)
        <button type="button" class="jv2-link" wire:click="back" wire:loading.attr="disabled">← Back</button>
    @endif
</div>
