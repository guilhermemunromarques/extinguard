<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main>
        {{ $slot }}
    </flux:main>

    <!-- Quick Floating Dark Mode Toggle for UI Testing -->
    <div class="fixed bottom-5 right-5 z-50" x-data="{
        darkMode: document.documentElement.classList.contains('dark'),
        toggle() {
            this.darkMode = !this.darkMode;
            document.documentElement.classList.toggle('dark', this.darkMode);
            localStorage.theme = this.darkMode ? 'dark' : 'light';
        }
    }">
        <flux:button variant="subtle" size="sm" class="shadow-lg bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700" @click="toggle()">
            <span x-text="darkMode ? '☀️ Light' : '🌙 Dark'"></span>
        </flux:button>
    </div>
</x-layouts::app.sidebar>
