<?php

use App\Models\Clinic;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Clinics')] class extends Component {
    public ?int $editingId = null;

    public string $name = '';

    public string $address = '';

    public string $phone = '';

    public string $fax = '';

    public string $email = '';

    public function create(): void
    {
        abort_unless(auth()->user()->can('patients.manage'), 403);

        $this->reset(['editingId', 'name', 'address', 'phone', 'fax', 'email']);

        Flux::modal('clinic-form')->show();
    }

    public function edit(int $id): void
    {
        abort_unless(auth()->user()->can('patients.manage'), 403);

        $clinic = Clinic::findOrFail($id);

        $this->editingId = $clinic->id;
        $this->name = $clinic->name;
        $this->address = (string) $clinic->address;
        $this->phone = (string) $clinic->phone;
        $this->fax = (string) $clinic->fax;
        $this->email = (string) $clinic->email;

        Flux::modal('clinic-form')->show();
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can('patients.manage'), 403);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'fax' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        Clinic::updateOrCreate(['id' => $this->editingId], array_map(
            fn (string $value) => $value === '' ? null : $value,
            $validated,
        ));

        Flux::modal('clinic-form')->close();

        Flux::toast(variant: 'success', text: __('Clinic saved.'));
    }

    public function delete(int $id): void
    {
        abort_unless(auth()->user()->can('patients.manage'), 403);

        Clinic::findOrFail($id)->delete();

        Flux::toast(variant: 'success', text: __('Clinic deleted.'));
    }

    /**
     * @return Collection<int, Clinic>
     */
    #[Computed]
    public function clinics(): Collection
    {
        return Clinic::orderBy('name')->get();
    }
}; ?>

<section class="w-full">
    <div class="relative mb-6 w-full">
        <flux:heading size="xl" level="1">{{ __('Clinics') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('Outpatient clinic locations') }}</flux:subheading>
        <flux:separator variant="subtle" />
    </div>

    @can('patients.manage')
        <div class="mb-4 flex justify-end">
            <flux:button variant="primary" icon="plus" wire:click="create">{{ __('New clinic') }}</flux:button>
        </div>
    @endcan

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Address') }}</flux:table.column>
            <flux:table.column>{{ __('Phone') }}</flux:table.column>
            <flux:table.column>{{ __('Fax') }}</flux:table.column>
            <flux:table.column>{{ __('Email') }}</flux:table.column>
            <flux:table.column>{{ __('Actions') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->clinics as $clinic)
                <flux:table.row :key="$clinic->id">
                    <flux:table.cell variant="strong">{{ $clinic->name }}</flux:table.cell>
                    <flux:table.cell>{{ $clinic->address }}</flux:table.cell>
                    <flux:table.cell>{{ $clinic->phone }}</flux:table.cell>
                    <flux:table.cell>{{ $clinic->fax }}</flux:table.cell>
                    <flux:table.cell>{{ $clinic->email }}</flux:table.cell>
                    <flux:table.cell>
                        @can('patients.manage')
                            <div class="flex gap-2">
                                <flux:button size="sm" variant="ghost" wire:click="edit({{ $clinic->id }})">{{ __('Edit') }}</flux:button>
                                <flux:button size="sm" variant="ghost" wire:click="delete({{ $clinic->id }})" wire:confirm="{{ __('Delete this clinic? Its visits are kept but will no longer show a clinic.') }}">{{ __('Delete') }}</flux:button>
                            </div>
                        @endcan
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">{{ __('No clinics yet.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="clinic-form" class="md:w-96">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId ? __('Edit clinic') : __('New clinic') }}</flux:heading>
            <flux:input wire:model="name" :label="__('Name')" required autofocus />
            <flux:input wire:model="address" :label="__('Address')" :description="__('Included in text reminders so patients know where to go.')" />
            <flux:input wire:model="phone" :label="__('Phone')" :description="__('Included in text reminders as the number to call to reschedule.')" />
            <flux:input wire:model="fax" :label="__('Fax')" />
            <flux:input wire:model="email" type="email" :label="__('Email')" />
            <div class="flex">
                <flux:spacer />
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
