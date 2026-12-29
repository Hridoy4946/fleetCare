@extends('layouts.app')

@section('title', 'Vendors')
@section('page-title', 'Vendors & Repair Shops')

@section('content')
<div class="space-y-6">
    @if(session('success'))
        <div class="rounded-lg bg-green-100 p-4 text-green-800">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="rounded-lg bg-red-100 p-4 text-red-800">
            <ul class="list-disc pl-5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="rounded-xl border bg-white p-5">
        <h2 class="mb-4 text-lg font-semibold">
            {{ $editing->exists ? 'Edit vendor' : 'Add vendor' }}
        </h2>

        @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST"
              action="{{ $editing->exists
                  ? route('vendors.update', $editing->getKey())
                  : route('vendors.store') }}"
              class="grid gap-4 md:grid-cols-2">
            @csrf
            @if($editing->exists)
                @method('PUT')
            @endif

            @foreach([
                'business_name' => 'Business name',
                'contact_person' => 'Contact person',
                'phone' => 'Phone',
                'email' => 'Email (optional)',
            ] as $field => $label)
                <label class="block text-sm font-medium">
                    {{ $label }}
                    <input
                        name="{{ $field }}"
                        type="{{ $field === 'email' ? 'email' : 'text' }}"
                        value="{{ old($field, $editing->{$field}) }}"
                        @required($field !== 'email')
                        class="mt-1 w-full rounded border p-2">
                </label>
            @endforeach

            <label class="block text-sm font-medium">
                Vendor type
                <select name="vendor_type"
                        required
                        class="mt-1 w-full rounded border p-2">
                    @foreach(\App\Models\Vendor::TYPES as $value => $label)
                        <option value="{{ $value }}"
                            @selected(old('vendor_type', $editing->vendor_type) === $value)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </label>

            <label class="block text-sm font-medium">
                Status
                <select name="is_active"
                        class="mt-1 w-full rounded border p-2">
                    <option value="1"
                        @selected((string) old('is_active', (int) $editing->is_active) === '1')>
                        Active
                    </option>
                    <option value="0"
                        @selected((string) old('is_active', (int) $editing->is_active) === '0')>
                        Inactive
                    </option>
                </select>
            </label>

            <label class="block text-sm font-medium md:col-span-2">
                Address
                <textarea name="address" required rows="2"
                          class="mt-1 w-full rounded border p-2">{{ old('address', $editing->address) }}</textarea>
            </label>

            <fieldset class="md:col-span-2">
                <legend class="mb-2 text-sm font-medium">
                    Service specialties
                </legend>
                <div class="grid gap-2 md:grid-cols-3">
                    @foreach(\App\Models\Vendor::SPECIALTIES as $specialty)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox"
                                   name="service_specialties[]"
                                   value="{{ $specialty }}"
                                   @checked(in_array(
                                       $specialty,
                                       old('service_specialties', $errors->any()
                                           ? []
                                           : ($editing->service_specialties ?? []))
                                   ))>
                            {{ $specialty }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <label class="block text-sm font-medium md:col-span-2">
                Notes (optional)
                <textarea name="notes" rows="2"
                          class="mt-1 w-full rounded border p-2">{{ old('notes', $editing->notes) }}</textarea>
            </label>

            <div class="flex items-center gap-4 md:col-span-2">
                <button class="rounded bg-blue-700 px-5 py-2 text-white">
                    {{ $editing->exists ? 'Save changes' : 'Add vendor' }}
                </button>
                @if($editing->exists)
                    <a href="{{ route('vendors.index') }}"
                       class="text-blue-700">Cancel editing</a>
                @endif
            </div>
        </form>
@endif
    </section>

    <section class="rounded-xl border bg-white p-5">
        <h2 class="mb-4 text-lg font-semibold">Vendor directory</h2>

        <form method="GET" action="{{ route('vendors.index') }}"
              class="mb-4 flex flex-wrap gap-2">
            <select name="type" aria-label="Vendor type" class="border rounded p-2"><option value="">All types</option>@foreach(\App\Models\Vendor::TYPES as $key=>$label)<option value="{{ $key }}" @selected(request('type')===$key)>{{ $label }}</option>@endforeach</select>
            <select name="active" aria-label="Vendor status" class="border rounded p-2"><option value="">All statuses</option><option value="1" @selected(request('active')==='1')>Active</option><option value="0" @selected(request('active')==='0')>Inactive</option></select>
            <input name="search"
                   value="{{ request('search') }}"
                   placeholder="Search name, contact, phone, email or reference"
                   aria-label="Search vendors"
                   class="w-full rounded border p-2">
            <button class="rounded bg-slate-800 px-4 py-2 text-white">
                Search
            </button>
            <a href="{{ route('vendors.index') }}"
               class="px-2 py-2 text-blue-700">Reset</a>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-100">
                    <tr>
                        <th class="p-3">Vendor</th>
                        <th class="p-3">Type</th>
                        <th class="p-3">Contact</th>
                        <th class="p-3">Status</th>
                        <th class="p-3">Score</th>
                        <th class="p-3">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($vendors as $vendor)
                        @php
                            $report = $scores[(string) $vendor->getKey()];
                        @endphp
                        <tr class="border-b">
                            <td class="p-3">
                                <div class="font-semibold">
                                    <a class="text-blue-700 hover:underline" href="{{ route('vendors.show',$vendor) }}">{{ $vendor->business_name }}</a>
                                </div>
                                <div class="text-xs text-slate-500">
                                    {{ $vendor->vendor_ref }}
                                </div>
                            </td>
                            <td class="p-3">{{ $vendor->getTypeLabel() }}</td>
                            <td class="p-3">
                                {{ $vendor->contact_person }}<br>
                                {{ $vendor->phone }}
                            </td>
                            <td class="p-3">
                                {{ $vendor->is_active ? 'Active' : 'Inactive' }}
                            </td>
                            <td class="p-3">
                                {{ $report['is_rated']
                                    ? number_format($report['overall_score'], 1) . '/100'
                                    : 'Not rated' }}
                                <div class="text-xs text-slate-500">
                                    {{ $report['qualifying_jobs'] }} completed jobs
                                </div>
                            </td>
                            <td class="p-3">
                                <a href="{{ route('vendors.index', [
                                    'edit' => (string) $vendor->getKey()
                                ]) }}" class="text-blue-700">
                                    Edit
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-6 text-center text-slate-500">
                                No vendors found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $vendors->links() }}</div>
    </section>
</div>
@endsection
