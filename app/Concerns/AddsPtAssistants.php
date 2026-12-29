<?php

namespace App\Concerns;

use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * A PT Assistant dropdown that staff can add names to as they go.
 */
trait AddsPtAssistants
{
    public string $new_pt_assistant = '';

    /**
     * Put the PT Assistant just added into the form.
     */
    abstract protected function selectPtAssistant(User $ptAssistant): void;

    public function canAddPtAssistants(): bool
    {
        return auth()->user()->can('patients.manage')
            && ! auth()->user()->isRestrictedToAssignedPatients();
    }

    /**
     * Add the typed name as a PT Assistant without a login, and select them.
     */
    public function addPtAssistant(): void
    {
        abort_unless($this->canAddPtAssistants(), 403);

        $this->validate(
            ['new_pt_assistant' => ['required', 'string', 'max:255']],
            attributes: ['new_pt_assistant' => __('name')],
        );

        $this->selectPtAssistant(User::findOrAddPtAssistant($this->new_pt_assistant));
        $this->new_pt_assistant = '';

        unset($this->ptAssistants);
    }

    /**
     * A name typed but never added with the button still counts on save.
     */
    protected function addPendingPtAssistant(): void
    {
        if (trim($this->new_pt_assistant) !== '') {
            $this->addPtAssistant();
        }
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function ptAssistants(): Collection
    {
        return User::havingRole(User::ROLE_PT_ASSISTANT)->orderBy('name')->get();
    }
}
