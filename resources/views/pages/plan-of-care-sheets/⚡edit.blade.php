<?php

use App\Models\PlanOfCareSheet;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Plan of Care')] class extends Component {
    public ?PlanOfCareSheet $planOfCareSheet = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(?PlanOfCareSheet $planOfCareSheet = null): void
    {
        abort_unless(auth()->user()->can('notes.manage'), 403);

        $this->planOfCareSheet = $planOfCareSheet?->exists ? $planOfCareSheet : null;
        $this->data = $this->planOfCareSheet?->formData() ?? PlanOfCareSheet::blankData();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        $text = ['nullable', 'string', 'max:255'];
        $date = ['nullable', 'date'];

        $rules = [
            'data.patient_name' => ['required', 'string', 'max:255'],
            'data.dob' => $date,
            'data.precautions' => $text,
            'data.md_diagnosis' => $text,
            'data.pt_diagnosis' => $text,
            'data.ie_date' => $date,
            'data.payer_type' => ['nullable', Rule::in(PlanOfCareSheet::payerTypes())],
        ];

        foreach (PlanOfCareSheet::items() as $key => $item) {
            $rules["data.items.{$key}.checked"] = ['boolean'];

            foreach (PlanOfCareSheet::parts($item['template']) as $part) {
                if ($part['type'] === 'text') {
                    continue;
                }

                $field = "data.items.{$key}.{$part['name']}";

                if ($part['type'] === 'blank') {
                    $rules[$field] = ['nullable', 'string', PlanOfCareSheet::isShortBlank($part['name']) ? 'max:20' : 'max:150'];
                } elseif ($part['multiple']) {
                    $rules[$field] = ['array'];
                    $rules["{$field}.*"] = [Rule::in($part['options'])];
                } else {
                    $rules[$field] = ['nullable', Rule::in($part['options'])];
                }
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        $attributes = [
            'data.patient_name' => __('patient name'),
            'data.dob' => __('DOB'),
            'data.precautions' => __('precautions'),
            'data.md_diagnosis' => __('MD Dx'),
            'data.pt_diagnosis' => __('PT Dx'),
            'data.ie_date' => __('IE date'),
            'data.payer_type' => __('payer type'),
        ];

        foreach (PlanOfCareSheet::items() as $key => $item) {
            foreach (PlanOfCareSheet::parts($item['template']) as $part) {
                if ($part['type'] !== 'text') {
                    $name = $item['label'].' '.str_replace('_', ' ', $part['name']);
                    $attributes["data.items.{$key}.{$part['name']}"] = $name;
                    $attributes["data.items.{$key}.{$part['name']}.*"] = $name;
                }
            }
        }

        return $attributes;
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can('notes.manage'), 403);

        $this->data = PlanOfCareSheet::withoutUntickedItems($this->data);

        $this->validate();

        $attributes = [
            'patient_name' => $this->data['patient_name'],
            'md_diagnosis' => $this->data['md_diagnosis'],
            'pt_diagnosis' => $this->data['pt_diagnosis'],
            'data' => $this->data,
        ];

        if ($this->planOfCareSheet) {
            $this->planOfCareSheet->update($attributes);
        } else {
            $this->planOfCareSheet = PlanOfCareSheet::create([...$attributes, 'created_by' => auth()->id()]);
        }

        Flux::toast(variant: 'success', text: __('Plan of care saved.'));

        $this->redirect(route('plan-of-care-sheets.show', $this->planOfCareSheet), navigate: true);
    }
}; ?>

<section class="w-full">
    <div class="relative mb-6 w-full">
        <flux:heading size="xl" level="1">{{ $planOfCareSheet ? __('Edit plan of care') : __('New plan of care') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('Tick a treatment to fill in its blanks. Unticked treatments print empty.') }}</flux:subheading>
        <flux:separator variant="subtle" />
    </div>

    @php($section = 'space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700')

    <form wire:submit="save" class="max-w-5xl space-y-8">
        @if ($errors->any())
            <flux:callout variant="danger" icon="exclamation-triangle" :heading="__('Some fields need fixing.')">
                <flux:callout.text>
                    <ul class="list-disc ps-5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </flux:callout.text>
            </flux:callout>
        @endif

        <div class="{{ $section }}">
            <flux:heading size="lg">{{ __('Patient') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-4">
                <flux:input wire:model="data.patient_name" :label="__('Patient name')" required class="sm:col-span-2" />
                <flux:input wire:model="data.dob" type="date" :label="__('DOB')" />
                <flux:input wire:model="data.ie_date" type="date" :label="__('IE date')" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="data.md_diagnosis" :label="__('MD Dx')" />
                <flux:input wire:model="data.pt_diagnosis" :label="__('PT Dx')" />
                <flux:input wire:model="data.precautions" :label="__('Precaution/s')" />
                <flux:select wire:model="data.payer_type" :label="__('Payer type')">
                    <flux:select.option value="">{{ __('Not set') }}</flux:select.option>
                    @foreach (PlanOfCareSheet::payerTypes() as $payerType)
                        <flux:select.option :value="$payerType">{{ $payerType }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        @foreach (PlanOfCareSheet::sections() as $sectionKey => $sheetSection)
            <div class="{{ $section }}" wire:key="section-{{ $sectionKey }}">
                <flux:heading size="lg">{{ $sheetSection['title'] }}</flux:heading>

                <div class="divide-y divide-zinc-100 dark:divide-zinc-700">
                    @foreach ($sheetSection['items'] as $key => $item)
                        <div class="flex flex-col gap-2 py-2 sm:min-h-12 sm:flex-row sm:items-center sm:gap-4" wire:key="item-{{ $key }}">
                            <div class="sm:w-60 sm:shrink-0">
                                <flux:field variant="inline">
                                    <flux:checkbox wire:model="data.items.{{ $key }}.checked" />
                                    <flux:label>{{ $item['label'] }}</flux:label>
                                </flux:field>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 text-sm" x-show="$wire.data.items.{{ $key }}.checked" x-cloak>
                                @foreach (PlanOfCareSheet::parts($item['template']) as $part)
                                    @php($field = isset($part['name']) ? "data.items.{$key}.{$part['name']}" : null)
                                    @php($name = isset($part['name']) ? $item['label'].' '.str_replace('_', ' ', $part['name']) : null)

                                    @if ($part['type'] === 'text')
                                        <span>{{ $part['text'] }}</span>
                                    @elseif ($part['type'] === 'blank')
                                        <div class="{{ PlanOfCareSheet::isShortBlank($part['name']) ? 'w-20' : 'w-52' }}">
                                            <flux:input wire:model="{{ $field }}" size="sm" :aria-label="$name" />
                                        </div>
                                    @elseif ($part['multiple'])
                                        @foreach ($part['options'] as $option)
                                            <flux:field variant="inline">
                                                <flux:checkbox wire:model="{{ $field }}" value="{{ $option }}" />
                                                <flux:label>{{ $option }}</flux:label>
                                            </flux:field>
                                        @endforeach
                                    @else
                                        <div class="w-36">
                                            <flux:select wire:model="{{ $field }}" size="sm" :aria-label="$name">
                                                <flux:select.option value="">{{ __('Choose') }}</flux:select.option>
                                                @foreach ($part['options'] as $option)
                                                    <flux:select.option :value="$option">{{ $option }}</flux:select.option>
                                                @endforeach
                                            </flux:select>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="{{ $section }}">
            @foreach (PlanOfCareSheet::fixedLines() as $line)
                <div class="flex items-center gap-2">
                    <flux:text>{{ $line }}</flux:text>
                    <flux:badge size="sm" icon="lock-closed">{{ __('Fixed') }}</flux:badge>
                </div>
            @endforeach
        </div>

        <div class="flex items-center gap-2">
            <flux:button :href="$planOfCareSheet ? route('plan-of-care-sheets.show', $planOfCareSheet) : route('plan-of-care-sheets.index')" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>
            <flux:spacer />
            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
        </div>
    </form>
</section>
