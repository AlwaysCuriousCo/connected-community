{{-- A labelled text box. Ctrl or Cmd with Enter sends the form. --}}
<label class="block space-y-2">
    <span class="block text-sm font-medium text-gray-950 dark:text-white">{{ $label }}</span>
    <x-filament::input.wrapper :valid="! $errors->has($model)">
        <textarea
            wire:model="{{ $model }}"
            rows="{{ $rows ?? 3 }}"
            maxlength="{{ \App\Models\Comment::MAX_LENGTH }}"
            x-on:keydown.enter.meta.prevent="$el.form.requestSubmit()"
            x-on:keydown.enter.ctrl.prevent="$el.form.requestSubmit()"
            class="block w-full resize-y border-none bg-transparent px-3 py-2 text-base text-gray-950 outline-none focus:ring-0 sm:text-sm dark:text-white"
        ></textarea>
    </x-filament::input.wrapper>
    @error($model)
        <span role="alert" class="block text-sm text-danger-600 dark:text-danger-400">{{ $message }}</span>
    @enderror
</label>
