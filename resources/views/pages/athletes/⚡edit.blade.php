<?php

use App\Models\Athlete;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Athlete Registration')] class extends Component {
    #[Locked]
    public ?Athlete $athlete = null;

    /** @var array<string, mixed> */
    public array $form = [
        'name' => '',
        'date_of_birth' => '',
        'phone' => '',
        'email' => '',
        'address' => '',
        'sport' => '',
        'team' => '',
        'position' => '',
        'guardian_name' => '',
        'guardian_phone' => '',
        'emergency_contact_name' => '',
        'emergency_contact_phone' => '',
        'medical_notes' => '',
        'goals' => '',
        'session_rate' => '',
        'status' => Athlete::STATUS_ACTIVE,
        'sms_reminders_opt_in' => false,
    ];

    public function mount(?Athlete $athlete = null): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        $this->athlete = $athlete?->exists ? $athlete : null;

        if ($this->athlete) {
            $this->form = [
                ...array_map(fn ($value) => $value ?? '', $this->athlete->only(array_keys($this->form))),
                'date_of_birth' => $this->athlete->date_of_birth?->toDateString() ?? '',
            ];
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        $text = ['nullable', 'string', 'max:255'];
        $longText = ['nullable', 'string', 'max:5000'];

        return [
            'form.name' => ['required', 'string', 'max:255'],
            'form.date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'form.phone' => $text,
            'form.email' => ['nullable', 'email', 'max:255'],
            'form.address' => $text,
            'form.sport' => $text,
            'form.team' => $text,
            'form.position' => $text,
            'form.guardian_name' => $text,
            'form.guardian_phone' => $text,
            'form.emergency_contact_name' => $text,
            'form.emergency_contact_phone' => $text,
            'form.medical_notes' => $longText,
            'form.goals' => $longText,
            'form.session_rate' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999'],
            'form.status' => ['required', Rule::in(Athlete::statuses())],
            'form.sms_reminders_opt_in' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return collect($this->form)
            ->mapWithKeys(fn ($value, string $field) => ["form.{$field}" => str_replace('_', ' ', $field)])
            ->all();
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        $attributes = array_map(fn ($value) => $value === '' ? null : $value, $this->validate()['form']);

        if ($this->athlete) {
            $this->athlete->update($attributes);
        } else {
            $this->athlete = Athlete::create([...$attributes, 'created_by' => auth()->id()]);
        }

        Flux::toast(variant: 'success', text: __('Athlete saved.'));

        $this->redirect(route('athletes.show', $this->athlete), navigate: true);
    }
}; ?>

<section class="w-full">
    <div class="relative mb-6 w-full">
        <flux:heading size="xl" level="1">{{ $athlete ? __('Edit athlete') : __('Athlete registration') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('Only the name and session rate are required.') }}</flux:subheading>
        <flux:separator variant="subtle" />
    </div>

    @php($section = 'space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700')

    <form wire:submit="save" class="max-w-4xl space-y-6">
        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Athlete') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.name" :label="__('Full name')" required />
                <flux:input wire:model="form.date_of_birth" type="date" :label="__('Date of birth')" />
                <flux:input wire:model="form.phone" type="tel" :label="__('Mobile phone')" />
                <flux:input wire:model="form.email" type="email" :label="__('Email')" />
                <flux:input wire:model="form.address" :label="__('Address')" class="sm:col-span-2" />
            </div>
        </div>

        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Sport') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="form.sport" :label="__('Sport')" />
                <flux:input wire:model="form.team" :label="__('Team / school')" />
                <flux:input wire:model="form.position" :label="__('Position / event')" />
            </div>
            <flux:textarea wire:model="form.goals" rows="2" :label="__('Training goals')" />
        </div>

        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Contacts and health') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.guardian_name" :label="__('Parent / guardian (if under 18)')" />
                <flux:input wire:model="form.guardian_phone" type="tel" :label="__('Parent / guardian phone')" />
                <flux:input wire:model="form.emergency_contact_name" :label="__('Emergency contact')" />
                <flux:input wire:model="form.emergency_contact_phone" type="tel" :label="__('Emergency contact phone')" />
            </div>
            <flux:textarea wire:model="form.medical_notes" rows="3" :label="__('Injuries, conditions and allergies')" :description="__('Shown on the training board while they train.')" />
        </div>

        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Payment') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.session_rate" type="number" min="0" step="0.01" :label="__('Rate per session ($)')" :description="__('Applies to new sessions. Past sessions keep their price.')" required />
                <flux:select wire:model="form.status" :label="__('Status')" :description="__('Inactive athletes are kept but not offered on the board.')">
                    <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
                    <flux:select.option value="inactive">{{ __('Inactive') }}</flux:select.option>
                </flux:select>
            </div>
            <flux:checkbox wire:model="form.sms_reminders_opt_in" :label="__('Agreed to receive payment reminders by text')" :description="__('For athletes under 18, texts go to the parent or guardian phone, whose agreement is needed.')" />
        </div>

        <div class="flex items-center gap-2">
            <flux:button :href="$athlete ? route('athletes.show', $athlete) : route('athletes.index')" wire:navigate>{{ __('Cancel') }}</flux:button>
            <flux:spacer />
            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
        </div>
    </form>
</section>
