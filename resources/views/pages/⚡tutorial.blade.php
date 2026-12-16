<?php

use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Tutorial')] class extends Component {
    /**
     * The video's chapters, with the second each one starts at.
     *
     * @return array<int, array{start: int, title: string, steps: array<int, string>}>
     */
    public function chapters(): array
    {
        return json_decode(file_get_contents(resource_path('tutorial/chapters.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * A media URL that changes when the file does, so a new recording isn't hidden by the browser cache.
     */
    public function mediaUrl(string $file): string
    {
        return route('tutorial.media', ['file' => $file, 'v' => filemtime(resource_path("tutorial/{$file}"))]);
    }
}; ?>

<section
    class="w-full"
    x-data="{
        chapters: @js(array_column($this->chapters(), 'start')),
        current: 0,
        track() {
            this.current = Math.max(0, this.chapters.findLastIndex((start) => this.$refs.video.currentTime >= start));
        },
        play(index) {
            this.$refs.video.currentTime = this.chapters[index];
            this.$refs.video.play();
            this.$refs.video.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        },
    }"
>
    <div class="relative mb-6 w-full">
        <flux:heading size="xl" level="1">{{ __('Tutorial') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('Watch the whole tour, or pick the part you need') }}</flux:subheading>
        <flux:separator variant="subtle" />
    </div>

    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <video
            x-ref="video"
            x-on:timeupdate="track()"
            x-on:seeked="track()"
            controls
            playsinline
            preload="metadata"
            poster="{{ $this->mediaUrl('poster.jpg') }}"
            class="aspect-video w-full rounded-xl border border-zinc-200 bg-black dark:border-zinc-700"
        >
            <source src="{{ $this->mediaUrl('tutorial.mp4') }}" type="video/mp4">
            <track default kind="captions" srclang="en" label="English" src="{{ $this->mediaUrl('captions.vtt') }}">
        </video>

        <nav aria-label="{{ __('Chapters') }}">
            <ol class="space-y-1">
                @foreach ($this->chapters() as $index => $chapter)
                    <li wire:key="chapter-{{ $index }}">
                        <button
                            type="button"
                            x-on:click="play({{ $index }})"
                            x-bind:aria-current="current === {{ $index }} ? 'true' : null"
                            x-bind:class="current === {{ $index }} ? 'bg-zinc-100 dark:bg-zinc-700' : 'hover:bg-zinc-50 dark:hover:bg-zinc-700/50'"
                            class="flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-start text-sm"
                        >
                            <span class="font-medium">{{ $chapter['title'] }}</span>
                            <span class="tabular-nums text-zinc-500">{{ sprintf('%d:%02d', intdiv($chapter['start'], 60), $chapter['start'] % 60) }}</span>
                        </button>
                    </li>
                @endforeach
            </ol>
        </nav>
    </div>

    <div class="mt-10 max-w-4xl">
        <flux:heading size="lg" level="2">{{ __('Written steps') }}</flux:heading>
        <flux:text class="mt-1">{{ __('What you see depends on your role, so some menu items in the video may not appear for you.') }}</flux:text>
        <div class="mt-6 grid gap-x-10 gap-y-8 md:grid-cols-2">
            @foreach ($this->chapters() as $index => $chapter)
                <div wire:key="steps-{{ $index }}">
                    <flux:heading level="3">{{ $chapter['title'] }}</flux:heading>
                    <ol class="mt-2 list-decimal space-y-1 ps-5 text-sm text-zinc-600 dark:text-zinc-300">
                        @foreach ($chapter['steps'] as $step)
                            <li>{{ $step }}</li>
                        @endforeach
                    </ol>
                </div>
            @endforeach
        </div>
    </div>
</section>
