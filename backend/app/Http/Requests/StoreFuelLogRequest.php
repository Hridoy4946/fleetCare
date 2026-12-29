<?php

namespace App\Http\Requests;

use App\Models\Driver;
use App\Models\FuelLog;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Services\TripCostService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validates a new fuel log (Feature 7).
 *
 * Fleet managers log on behalf of any driver and may backdate the fill.
 * Company drivers always log as themselves, timestamped now; any driver_id or
 * logged_at they send is ignored. The rule that the odometer must exceed the
 * previous fill lives in FuelEfficiencyService, which checks it under a lock.
 */
class StoreFuelLogRequest extends FormRequest
{
    private const OBJECT_ID = 'regex:/^[a-f0-9]{24}$/i';

    /** Litres may exceed the listed tank size by this factor (filler neck, pump rounding). */
    private const TANK_OVERFILL_FACTOR = 1.05;

    private ?Driver $driverProfile = null;

    public function authorize(): bool
    {
        if ($this->isManager()) {
            return true;
        }

        // Drivers need a linked profile in the drivers collection.
        return $this->driverProfile() !== null;
    }

    public function rules(): array
    {
        $manager = $this->isManager();

        return [
            'vehicle_id'        => ['required', 'string', self::OBJECT_ID],
            'driver_id'         => $manager ? ['required', 'string', self::OBJECT_ID] : ['exclude'],
            'trip_id'           => ['nullable', 'string', self::OBJECT_ID],
            'liters'            => ['required', 'numeric', 'gt:0', 'max:1000'],
            'cost'              => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'odometer'          => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'logged_at'         => $manager ? ['nullable', 'date', 'before_or_equal:now'] : ['exclude'],
            'fuel_station'      => ['nullable', 'string', 'max:120'],
            'receipt_reference' => ['nullable', 'string', 'max:60'],
            'notes'             => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return [
            'vehicle_id' => 'vehicle',
            'driver_id'  => 'driver',
            'trip_id'    => 'trip',
            'liters'     => 'litres',
            'cost'       => 'total cost',
            'logged_at'  => 'fill date',
        ];
    }

    public function messages(): array
    {
        return [
            'vehicle_id.regex' => 'Select a vehicle from the list.',
            'driver_id.regex'  => 'Select a driver from the list.',
            'trip_id.regex'    => 'Select a trip from the list.',
        ];
    }

    /**
     * Cross-document checks that run once the basic rules pass.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $vehicle = Vehicle::find($this->input('vehicle_id'));

                if ($vehicle === null) {
                    $validator->errors()->add('vehicle_id', 'The selected vehicle does not exist.');

                    return;
                }

                if ($vehicle->lifecycle_state === Vehicle::LIFECYCLE_RETIRED) {
                    $validator->errors()->add('vehicle_id', 'Fuel cannot be logged for a retired vehicle.');
                }

                $capacity = (float) $vehicle->fuel_capacity_l;

                if ($capacity > 0 && (float) $this->input('liters') > $capacity * self::TANK_OVERFILL_FACTOR) {
                    $validator->errors()->add('liters', sprintf(
                        'Litres exceed this vehicle\'s %s L tank. Check the pump reading.',
                        rtrim(rtrim(number_format($capacity, 1), '0'), '.'),
                    ));
                }

                $driverId = $this->resolvedDriverId();

                if ($this->isManager() && Driver::find($driverId) === null) {
                    $validator->errors()->add('driver_id', 'The selected driver does not exist.');
                }

                if ($tripId = $this->input('trip_id')) {
                    $trip = Trip::find($tripId);

                    if ($trip === null || (string) $trip->vehicle_id !== (string) $vehicle->getKey()) {
                        $validator->errors()->add('trip_id', 'The selected trip does not belong to this vehicle.');
                    } elseif ((string) $trip->driver_id !== $driverId) {
                        $validator->errors()->add('trip_id', 'The selected trip was assigned to a different driver.');
                    } elseif ($error = app(TripCostService::class)->allocationError($trip, $this->isManager() ? null : $driverId)) {
                        $validator->errors()->add('trip_id', $error);
                    }
                }
            },
        ];
    }

    /**
     * Validated input ready for FuelEfficiencyService::recordFuelLog().
     */
    public function fuelLogData(): array
    {
        return array_merge($this->validated(), [
            'driver_id'   => $this->resolvedDriverId(),
            'recorded_by' => (string) $this->user()->getKey(),
        ]);
    }

    public function isManager(): bool
    {
        return FuelLog::managesFleet($this->user());
    }

    public function driverProfile(): ?Driver
    {
        return $this->driverProfile ??= FuelLog::driverProfileFor($this->user());
    }

    private function resolvedDriverId(): string
    {
        return $this->isManager()
            ? (string) $this->input('driver_id')
            : (string) $this->driverProfile()?->getKey();
    }
}
