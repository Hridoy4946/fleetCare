<?php

namespace App\Http\Requests;

use App\Models\Driver;
use App\Models\FuelLog;
use App\Models\TollExpense;
use App\Models\Trip;
use App\Services\TripCostService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates a toll or parking expense (Feature 8).
 *
 * The vehicle and driver are always taken from the chosen trip, never from
 * input. Drivers may only use their own trips that are in progress or were
 * completed within TripCostService::DRIVER_RECENT_DAYS, and are timestamped
 * now. Managers may use any in-progress or completed trip and backdate.
 */
class StoreTollExpenseRequest extends FormRequest
{
    private ?Driver $driverProfile = null;

    private ?Trip $trip = null;

    public function authorize(): bool
    {
        return $this->isManager() || $this->driverProfile() !== null;
    }

    public function rules(): array
    {
        $manager = $this->isManager();

        return [
            'trip_id'       => ['required', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'type'          => ['required', Rule::in(array_keys(TollExpense::TYPES))],
            'location_name' => ['required', 'string', 'min:2', 'max:120'],
            'amount'        => ['required', 'numeric', 'gt:0', 'max:100000'],
            'receipt'       => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
            'logged_at'     => $manager ? ['nullable', 'date', 'before_or_equal:now'] : ['exclude'],
        ];
    }

    public function attributes(): array
    {
        return [
            'trip_id'       => 'trip',
            'type'          => 'expense type',
            'location_name' => 'location',
            'logged_at'     => 'date paid',
        ];
    }

    public function messages(): array
    {
        return [
            'trip_id.regex'  => 'Select a trip from the list.',
            'receipt.mimes'  => 'The receipt must be a photo (JPG or PNG) or a PDF.',
            'receipt.max'    => 'The receipt must be smaller than 4 MB.',
            'receipt.uploaded' => 'The receipt could not be uploaded. Try a smaller photo.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->has('trip_id')) {
                    return;
                }

                $trip = Trip::find($this->input('trip_id'));

                if ($trip === null) {
                    $validator->errors()->add('trip_id', 'The selected trip does not exist.');

                    return;
                }

                $driverId = $this->isManager() ? null : (string) $this->driverProfile()?->getKey();

                if ($error = app(TripCostService::class)->allocationError($trip, $driverId)) {
                    $validator->errors()->add('trip_id', $error);

                    return;
                }

                $this->trip = $trip;
            },
        ];
    }

    /**
     * Validated attributes for TollExpense::create(), without the uploaded file.
     */
    public function expenseData(): array
    {
        $data = $this->safe()->except(['receipt']);

        return array_merge($data, [
            'location_name' => trim($data['location_name']),
            'amount'        => round((float) $data['amount'], 2),
            'vehicle_id'    => (string) $this->trip()->vehicle_id,
            'driver_id'     => (string) $this->trip()->driver_id,
            'logged_by'     => (string) $this->user()->getKey(),
            'logged_at'     => $data['logged_at'] ?? now(),
        ]);
    }

    public function trip(): Trip
    {
        return $this->trip ??= Trip::findOrFail($this->input('trip_id'));
    }

    public function isManager(): bool
    {
        return FuelLog::managesFleet($this->user());
    }

    public function driverProfile(): ?Driver
    {
        return $this->driverProfile ??= FuelLog::driverProfileFor($this->user());
    }
}
