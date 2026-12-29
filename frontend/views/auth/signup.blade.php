@extends('layouts.guest')
@section('title', 'Sign Up')

@section('content')
<div class="min-h-screen flex items-center justify-center bg-slate-100 px-4 py-10">
    <div class="w-full max-w-sm">
        <div class="text-center mb-6">
            <h1 class="text-2xl font-bold text-slate-900">FleetCare</h1>
            <p class="text-sm text-slate-500 mt-1">Request an account</p>
        </div>

        <div class="bg-white rounded-2xl shadow-sm ring-1 ring-slate-200 p-7">
            <form method="POST" action="{{ route('signup.store') }}" class="space-y-4">
                @csrf
                @php $input = 'w-full border border-slate-300 rounded-lg px-3 py-2.5 text-sm text-slate-900 bg-white focus:ring-2 focus:ring-fleet-500 focus:outline-none'; @endphp

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1" for="name">Full name</label>
                    <input id="name" name="name" value="{{ old('name') }}" required maxlength="100" class="{{ $input }}" />
                    @error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1" for="email">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required class="{{ $input }}" />
                    @error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1" for="role">Role you are requesting</label>
                    <select id="role" name="role" required class="{{ $input }}">
                        <option value="">Select a role</option>
                        @foreach($roles as $value => $label)
                        <option value="{{ $value }}" @selected(old('role') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('role')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <fieldset data-role="internal_client" hidden disabled class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1" for="department">Department</label>
                        <select id="department" name="department" required class="{{ $input }}">
                            <option value="">Select a department</option>
                            @foreach($departments as $department)
                            <option value="{{ $department }}" @selected(old('department') === $department)>{{ $department }}</option>
                            @endforeach
                        </select>
                        @error('department')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                </fieldset>
                <fieldset data-role="driver" hidden disabled class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1" for="contact_phone">Phone number</label>
                        <input id="contact_phone" type="tel" name="contact_phone" value="{{ old('contact_phone') }}" required maxlength="20" class="{{ $input }}" />
                        @error('contact_phone')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1" for="NID">NID number</label>
                        <input id="NID" type="text" name="NID" value="{{ old('NID') }}" required maxlength="30" class="{{ $input }}" />
                        @error('NID')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1" for="license_number">Driving licence number</label>
                        <input id="license_number" type="text" name="license_number" value="{{ old('license_number') }}" required maxlength="50" class="{{ $input }}" />
                        @error('license_number')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1" for="license_class">Licence class</label>
                        <select id="license_class" name="license_class" required class="{{ $input }}">
                            <option value="">Select a class</option>
                            @foreach($licenseClasses as $value => $title)
                            <option value="{{ $value }}" @selected(old('license_class') === $value)>{{ $title }}</option>
                            @endforeach
                        </select>
                        @error('license_class')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1" for="license_expiry">Licence valid until</label>
                        <input id="license_expiry" type="date" name="license_expiry" value="{{ old('license_expiry') }}" required class="{{ $input }}" />
                        @error('license_expiry')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1" for="medical_clearance_expiry">Medical clearance valid until</label>
                        <input id="medical_clearance_expiry" type="date" name="medical_clearance_expiry" value="{{ old('medical_clearance_expiry') }}" required class="{{ $input }}" />
                        @error('medical_clearance_expiry')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                </fieldset>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1" for="password">Password</label>
                    <input id="password" type="password" name="password" autocomplete="new-password" required minlength="8" class="{{ $input }}" />
                    @error('password')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1" for="password_confirmation">Confirm password</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required minlength="8" class="{{ $input }}" />
                </div>

                <button type="submit" class="w-full py-2.5 text-sm font-semibold bg-fleet-700 text-white rounded-lg hover:bg-fleet-800 transition shadow-sm">
                    Send request
                </button>
            </form>
            <script>
                // Show only the fields the chosen role needs; disabled groups are not submitted.
                (() => {
                    const role = document.getElementById('role');
                    const sync = () => document.querySelectorAll('fieldset[data-role]').forEach((group) => {
                        group.hidden = group.disabled = group.dataset.role !== role.value;
                    });
                    role.addEventListener('change', sync);
                    sync();
                })();
            </script>
        </div>

        <p class="text-center text-sm text-slate-500 mt-5">
            Already have an account? <a href="{{ route('login') }}" class="font-semibold text-fleet-700 hover:underline">Sign in</a>
        </p>
    </div>
</div>
@endsection
