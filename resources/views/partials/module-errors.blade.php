@if($errors->any())<ul class="bg-red-50 text-red-700 p-4 mb-4">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
