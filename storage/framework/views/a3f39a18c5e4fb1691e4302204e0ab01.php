<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-100">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Login — FleetCare Portal</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="h-full flex items-center justify-center font-sans antialiased">
<div class="w-full max-w-sm p-6 bg-white rounded-2xl shadow-sm ring-1 ring-slate-200">
    <div class="text-center mb-6">
        <h1 class="text-2xl font-bold text-slate-800">FleetCare</h1>
        <p class="text-xs text-slate-500">Sign in to Enterprise Telematics Portal</p>
    </div>

    <?php if($errors->any()): ?>
    <div class="mb-4 p-3 bg-red-50 text-red-700 text-xs rounded-lg">
        <?php echo e($errors->first()); ?>

    </div>
    <?php endif; ?>

    <form method="POST" action="<?php echo e(route('login.submit')); ?>" class="space-y-4">
        <?php echo csrf_field(); ?>
        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Email</label>
            <input type="email" name="email" value="<?php echo e(old('email')); ?>" required autofocus
                   class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none" />
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Password</label>
            <input type="password" name="password" required
                   class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none" />
        </div>
        <div class="flex items-center gap-2">
            <input type="checkbox" name="remember" id="remember" class="rounded text-blue-600" />
            <label for="remember" class="text-xs text-slate-600">Remember me</label>
        </div>
        <button type="submit" class="w-full py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm font-semibold transition">
            Sign In
        </button>
    </form>
</div>
</body>
</html>

<?php /**PATH G:\Current\470\project\fleetCare\frontend\views/auth/login.blade.php ENDPATH**/ ?>