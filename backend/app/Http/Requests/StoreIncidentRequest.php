<?php

namespace App\Http\Requests;

use App\Models\Driver;
use App\Models\FuelLog;
use App\Models\Incident;
use App\Models\Trip;
use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates a new incident report (Feature 13).
 *
 * Drivers always report as themselves. Fleet managers may file a report on a
 * driver's behalf (e.g. phoned in) and must choose the driver. When a trip is
 * given it must belong to that driver and to the chosen vehicle.
 */
class StoreIncidentRequest extends FormRequest
{
    private const OBJECT_ID = 'regex:/^[a-f0-9]{24}$/i';

    private ?Driver $driverProfile = null;

    public function authorize(): bool
    {
        return $this->isManager() || $this->driverProfile() !== null;
    }

    public function rules(): array
    {
        return [
            'vehicle_id'   => ['required', 'string', self::OBJECT_ID],
            'driver_id'    => $this->isManager() ? ['required', 'string', self::OBJECT_ID] : ['exclude'],
            'trip_id'      => ['nullable', 'string', self::OBJECT_ID],
            'category'     => ['required', Rule::in(array_keys(Incident::CATEGORIES))],
            'severity'     => ['required', Rule::in(array_keys(Incident::SEVERITIES))],
            'location'     => ['required', 'string', 'min:3', 'max:255'],
            'occurred_at'  => ['required', 'date', 'before_or_equal:now'],
            'description'  => ['required', 'string', 'min:20', 'max:2000'],
            'photos'       => ['required', 'array', 'min:'.Incident::MIN_PHOTOS, 'max:'.Incident::MAX_PHOTOS],
            'photos.*'     => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function attributes(): array
    {
        return [
            'vehicle_id'  => 'vehicle',
            'driver_id'   => 'driver',
            'trip_id'     => 'trip',
            'occurred_at' => 'time of the incident',
            'photos.*'    => 'photo',
        ];
    }

    public function messages(): array
    {
        return [
            'photos.required'  => 'Add at least one photo of the scene or damage.',
            'photos.min'       => 'Add at least one photo of the scene or damage.',
            'photos.max'       => 'You can attach up to '.Incident::MAX_PHOTOS.' photos.',
            'photos.*.image'   => 'Each photo must be an image (JPG, PNG or WebP).',
            'photos.*.mimes'   => 'Each photo must be JPG, PNG or WebP.',
            'photos.*.max'     => 'Each photo must be smaller than 5 MB.',
            'photos.*.uploaded' => 'A photo could not be uploaded. Try again with fewer or smaller photos.',
            'description.min'  => 'Describe what happened in at least 20 characters.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $errors = $validator->errors();

                if ($errors->hasAny(['vehicle_id', 'driver_id', 'trip_id'])) {
                    return;
                }

                $vehicle = Vehicle::find($this->input('vehicle_id'));

                if ($vehicle === null) {
                    $errors->add('vehicle_id', 'The selected vehicle does not exist.');

                    return;
                }

                $driverId = $this->resolvedDriverId();

                if ($this->isManager() && Driver::find($driverId) === null) {
                    $errors->add('driver_id', 'The selected driver does not exist.');

                    return;
                }

                if ($tripId = $this->input('trip_id')) {
                    $trip = Trip::find($tripId);

                    if ($trip === null) {
                        $errors->add('trip_id', 'The selected trip does not exist.');
                    } elseif ((string) $trip->driver_id !== $driverId) {
                        $errors->add('trip_id', 'The selected trip belongs to a different driver.');
                    } elseif ((string) $trip->vehicle_id !== (string) $vehicle->getKey()) {
                        $errors->add('vehicle_id', 'This vehicle was not used on the selected trip.');
                    }
                }
            },
        ];
    }

    /**
     * Validated attributes for Incident::create(), without the uploaded photos.
     */
    public function incidentData(): array
    {
        $data = $this->safe()->except(['photos']);

        return array_merge($data, [
            'driver_id'   => $this->resolvedDriverId(),
            'trip_id'     => $data['trip_id'] ?? null,
            'location'    => trim($data['location']),
            'description' => trim($data['description']),
            'reported_by' => (string) $this->user()->getKey(),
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
