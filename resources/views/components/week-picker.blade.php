@props(['label' => null, 'placeholder' => __('Pick a week')])

{{-- Stores the week as plain text, e.g. "January 3-9, 2027", so it prints as is and older typed text still shows. --}}
<div
    x-data="{
        value: '',
        open: false,
        year: 0,
        month: 0,
        months: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        get weeks() {
            const weeks = [];
            const day = new Date(this.year, this.month, 1);
            day.setDate(1 - day.getDay());
            do {
                const days = [];
                for (let i = 0; i < 7; i++) {
                    days.push(new Date(day));
                    day.setDate(day.getDate() + 1);
                }
                weeks.push({ days, text: this.format(days[0], days[6]) });
            } while (day.getMonth() === this.month);
            return weeks;
        },
        format(start, end) {
            const from = `${this.months[start.getMonth()]} ${start.getDate()}`;
            if (start.getFullYear() !== end.getFullYear()) {
                return `${from}, ${start.getFullYear()} - ${this.months[end.getMonth()]} ${end.getDate()}, ${end.getFullYear()}`;
            }
            if (start.getMonth() !== end.getMonth()) {
                return `${from} - ${this.months[end.getMonth()]} ${end.getDate()}, ${end.getFullYear()}`;
            }
            return `${from}-${end.getDate()}, ${end.getFullYear()}`;
        },
        typedMonth() {
            const found = String(this.value ?? '').match(/([a-z]{3,})\.?\s+\d{1,2}\b.*?\b(\d{4})\b/i);
            const month = found ? this.months.findIndex((name) => name.toLowerCase().startsWith(found[1].toLowerCase().slice(0, 3))) : -1;
            return month < 0 ? new Date() : new Date(Number(found[2]), month, 1);
        },
        toggle() {
            this.open ? this.close() : this.show();
        },
        show() {
            const shown = this.typedMonth();
            this.year = shown.getFullYear();
            this.month = shown.getMonth();
            this.open = true;
        },
        close() {
            this.open = false;
        },
        move(months) {
            const shown = new Date(this.year, this.month + months, 1);
            this.year = shown.getFullYear();
            this.month = shown.getMonth();
        },
        pick(text) {
            this.value = text;
            this.close();
            this.$refs.trigger.focus();
        },
        isToday(day) {
            return day.toDateString() === new Date().toDateString();
        },
    }"
    x-modelable="value"
    x-on:click.outside="close()"
    x-on:keydown.escape.window="if (open) { close(); $refs.trigger.focus(); }"
    {{ $attributes->class('relative') }}
>
    <div wire:ignore>
        @if ($label)
            <div class="mb-2 flex"><flux:label>{{ $label }}</flux:label></div>
        @endif

        <button
            type="button"
            x-ref="trigger"
            x-on:click="toggle()"
            x-bind:aria-expanded="open"
            x-bind:aria-label="@js($label ?? $placeholder) + (value ? ': ' + value : '')"
            aria-haspopup="dialog"
            class="flex min-h-10 w-full items-center justify-between gap-2 rounded-lg border border-zinc-200 border-b-zinc-300/80 bg-white px-3 py-2 text-start text-base leading-5.5 shadow-xs sm:text-sm sm:leading-5.5 dark:border-white/10 dark:bg-white/10"
        >
            <span
                x-text="value || @js($placeholder)"
                x-bind:class="value ? 'text-zinc-700 dark:text-zinc-300' : 'text-zinc-400'"
            >{{ $placeholder }}</span>
            <flux:icon.calendar variant="mini" class="shrink-0 text-zinc-400" />
        </button>

        <div
            x-show="open"
            x-cloak
            role="dialog"
            aria-label="{{ __('Pick a week') }}"
            class="absolute start-0 z-20 mt-1 w-72 max-w-[calc(100vw-3rem)] rounded-lg border border-zinc-200 bg-white p-3 shadow-lg dark:border-zinc-600 dark:bg-zinc-800"
        >
            <div class="flex items-center justify-between">
                <flux:button type="button" size="sm" variant="ghost" icon="chevron-left" x-on:click="move(-1)" :aria-label="__('Previous month')" />
                <span class="text-sm font-medium text-zinc-800 dark:text-white" aria-live="polite" x-text="`${months[month]} ${year}`"></span>
                <flux:button type="button" size="sm" variant="ghost" icon="chevron-right" x-on:click="move(1)" :aria-label="__('Next month')" />
            </div>

            <div class="mt-2 grid grid-cols-7 text-center text-xs text-zinc-500 dark:text-zinc-400" aria-hidden="true">
                @foreach ([__('Sun'), __('Mon'), __('Tue'), __('Wed'), __('Thu'), __('Fri'), __('Sat')] as $dayName)
                    <span>{{ $dayName }}</span>
                @endforeach
            </div>

            <div class="mt-1">
                <template x-for="week in weeks" x-bind:key="week.text">
                    <button
                        type="button"
                        class="grid w-full grid-cols-7 rounded-md py-2 text-center text-sm"
                        x-on:click="pick(week.text)"
                        x-bind:aria-label="week.text"
                        x-bind:aria-pressed="week.text === value"
                        x-bind:class="week.text === value ? 'bg-accent text-accent-foreground' : 'text-zinc-800 hover:bg-zinc-100 dark:text-white dark:hover:bg-zinc-700'"
                    >
                        <template x-for="day in week.days" x-bind:key="day.getTime()">
                            <span
                                x-text="day.getDate()"
                                x-bind:class="{ 'opacity-40': day.getMonth() !== month, 'font-bold underline': isToday(day) }"
                            ></span>
                        </template>
                    </button>
                </template>
            </div>

            <div class="mt-2 flex justify-end" x-show="value">
                <flux:button type="button" size="sm" variant="ghost" x-on:click="pick('')">{{ __('Clear') }}</flux:button>
            </div>
        </div>
    </div>
</div>
