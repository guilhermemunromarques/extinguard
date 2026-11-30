@props([
    'sidebar' => false,
])

@if($sidebar)
    <flux:sidebar.brand :name="config('app.name', 'Laravel')" {{ $attributes }}>
        <!-- Using accent background with its matching foreground text token -->
        <x-slot name="logo" class="flex aspect-square size-12 items-center justify-center rounded-md bg-accent text-accent-foreground">
            <x-app-logo-icon class="size-12" context="sidebar" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="config('app.name', 'Laravel')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-12 items-center justify-center rounded-md bg-accent text-accent-foreground">
            <x-app-logo-icon class="size-12" context="default" />
        </x-slot>
    </flux:brand>
@endif
