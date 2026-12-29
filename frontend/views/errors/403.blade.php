<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Not part of your role — FleetCare Portal</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-6 font-sans">
    <main class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-8 text-center shadow-sm">
        <h1 class="text-xl font-semibold text-slate-800">This page isn’t part of your role</h1>
        <p class="mt-2 text-sm text-slate-600">Your account can open everything shown in its own menu. This page belongs to a different role.</p>
        <a href="{{ url('/') }}" class="mt-6 inline-block rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">Go to my home page</a>
    </main>
</body>
</html>
