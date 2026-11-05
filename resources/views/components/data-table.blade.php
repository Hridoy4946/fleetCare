{{-- resources/views/components/data-table.blade.php
     Usage:
       <x-data-table :headers="['Plate', 'Make', 'Status']">
           <tr>...</tr>
       </x-data-table>
--}}
@props(['headers' => []])

<div class="overflow-hidden rounded-xl shadow-sm ring-1 ring-slate-200 bg-white">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50">
                <tr>
                    @foreach($headers as $header)
                    <th scope="col"
                        class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                        {{ $header }}
                    </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
                {{ $slot }}
            </tbody>
        </table>
    </div>
</div>

