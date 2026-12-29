<?php

namespace App\Http\Requests;

use App\Models\FuelLog;
use App\Models\Incident;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a fleet manager's status change on an incident (Feature 13).
 *
 * Only the next step in open → under_investigation → closed is accepted, and
 * closing requires a closure note of at least Incident::MIN_CLOSURE_NOTE
 * characters. Incident::transitionTo() enforces the same rules again.
 */
class ResolveIncidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return FuelLog::managesFleet($this->user());
    }

    public function rules(): array
    {
        $closing = $this->input('status') === Incident::STATUS_CLOSED;

        return [
            'status'             => ['required', Rule::in($this->incident()->nextStatuses())],
            'investigation_note' => ['nullable', 'string', 'max:2000'],
            'closure_note'       => $closing
                ? ['required', 'string', 'min:'.Incident::MIN_CLOSURE_NOTE, 'max:2000']
                : ['nullable', 'string', 'max:2000'],
            'driver_at_fault'    => $closing ? ['required', Rule::in(['yes', 'no', 'undetermined'])] : ['exclude'],
        ];
    }

    public function attributes(): array
    {
        return [
            'closure_note'    => 'closure note',
            'driver_at_fault' => 'driver at fault',
        ];
    }

    public function messages(): array
    {
        return [
            'status.in'             => $this->incident()->status === Incident::STATUS_CLOSED
                ? 'This incident is already closed.'
                : 'That status change is not allowed from "'.$this->incident()->status_label.'".',
            'closure_note.required' => 'Write a closure note before closing the incident.',
            'closure_note.min'      => 'The closure note must be at least '.Incident::MIN_CLOSURE_NOTE.' characters.',
        ];
    }

    /** Trims notes so whitespace cannot satisfy the minimum length. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'closure_note'       => is_string($this->closure_note) ? trim($this->closure_note) : $this->closure_note,
            'investigation_note' => is_string($this->investigation_note) ? trim($this->investigation_note) : $this->investigation_note,
        ]);
    }

    public function incident(): Incident
    {
        return $this->route('incident');
    }

    public function note(): ?string
    {
        $note = $this->validated('status') === Incident::STATUS_CLOSED
            ? $this->validated('closure_note')
            : $this->validated('investigation_note');

        return $note === '' ? null : $note;
    }

    /** true / false, or null when undetermined or not closing. */
    public function driverAtFault(): ?bool
    {
        return match ($this->validated('driver_at_fault')) {
            'yes'   => true,
            'no'    => false,
            default => null,
        };
    }
}
