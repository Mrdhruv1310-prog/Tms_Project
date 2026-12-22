<?php

use App\Http\Controllers\ChatbotController;
use App\Http\Middleware\RedirectQueryToCipher;
use App\Livewire\CategoryManager;
use App\Livewire\CategoryReport;
use App\Livewire\Dashboard;
use App\Livewire\ExportTaskModal;
use App\Livewire\ForgetPasswordForm;
use App\Livewire\Forms\LoginForm;
use App\Livewire\GroupPerformance;
use App\Livewire\PasswordResetForm;
use App\Livewire\TaskDetailsModal;
use App\Livewire\TaskTable;
use App\Livewire\TeamPerformance;
use App\Livewire\UserGroupCard;
use App\Livewire\Users;
use App\Support\TaskUrlCipher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/password/reset/{token}', PasswordResetForm::class)->name('password.reset');
Route::get('/password/reset/c/{cipher}', function (string $cipher) {
    $decoded = TaskUrlCipher::decode($cipher, context: 'password_reset');
    $token = $decoded['token'] ?? $cipher;

    return redirect()->route('password.reset', ['token' => $token]);
})->where('cipher', '[A-Za-z0-9\-_]+')->name('password.reset.cipher');

Route::get('/forget-password', ForgetPasswordForm::class)->name('forget.password');
Route::get('/whatsapp', ForgetPasswordForm::class)->name('index');

Route::group(['middleware' => ['auth', 'prevent-back-history']], function () {
    Route::redirect('/', '/dashboard');
    Route::get('/dashboard', Dashboard::class)->name('dashboard');

    // Legacy readable URLs -> compact ciphered /tasks/{token}
    Route::get('/tasks/user/{status?}', function (Request $request, ?string $status = null) {
        $token = TaskUrlCipher::encode([
            'scope'   => 'user',
            'status'  => $status,
            'user_id' => $request->query('user_id'),
        ], context: 'tasks');

        return $token !== ''
            ? redirect()->route('tasks.cipher', ['token' => $token])
            : redirect()->route('tasks');
    })->name('tasks.user');

    Route::get('/tasks/category/{category}/{status?}', function (string $category, ?string $status = null) {
        $token = TaskUrlCipher::encode([
            'category' => urldecode($category),
            'status'   => $status,
        ], context: 'tasks');

        return $token !== ''
            ? redirect()->route('tasks.cipher', ['token' => $token])
            : redirect()->route('tasks');
    })->name('tasks.category');

    // Main TaskTable routes (query strings automatically become /tasks/{token})
    Route::get('/tasks', TaskTable::class)
        ->middleware(RedirectQueryToCipher::class)
        ->name('tasks');

    Route::get('/tasks/{token}', TaskTable::class)
        ->where('token', '[A-Za-z0-9\-_]+')
        ->name('tasks.cipher');

    // Ciphered Task Details route + legacy numeric ID redirect
    Route::get('/tasks/detail/{cipher}', TaskDetailsModal::class)
        ->where('cipher', '[A-Za-z0-9\-_]+')
        ->name('tasks.show');

    Route::get('/tasks/raw/{task}', function (string $task) {
        $cipher = TaskUrlCipher::encode(['task_id' => $task], context: 'task_detail');

        return $cipher !== ''
            ? redirect()->route('tasks.show', ['cipher' => $cipher])
            : redirect()->route('tasks');
    })->where('task', '[0-9]+')->name('tasks.show.legacy');

    Route::get('/categoryReport', CategoryReport::class)->name('categoryReport');
    Route::get('/teamPerformance', TeamPerformance::class)->name('teamPerformance');
    Route::get('/export', ExportTaskModal::class)->name('export');

    Route::group(['middleware' => function ($request, $next) {
        $user = $request->user();
        if (!$user || !in_array($user->role, ['super-admin', 'admin', 'hr', 'manager', 'employee'], true)) {
            abort(403, 'Unauthorized action.');
        }

        return $next($request);
    }], function () {
        Route::get('/categories', CategoryManager::class)->name('categories');
        Route::get('/users', Users::class)->name('users');
        Route::get('/manageusergroup', UserGroupCard::class)->name('manageusergroup');

        Route::get('/group/{cipher}', GroupPerformance::class)
            ->where('cipher', '[A-Za-z0-9\-_]+')
            ->name('group.details');

        Route::get('/group/id/{id}', function (string $id) {
            $cipher = TaskUrlCipher::encode(['group_id' => $id], context: 'group_detail');

            return $cipher !== ''
                ? redirect()->route('group.details', ['cipher' => $cipher])
                : redirect()->route('manageusergroup');
        })->where('id', '[0-9]+')->name('group.details.legacy');
    });
});

Route::middleware(['guest'])->group(function () {
    Route::get('/login', LoginForm::class)->name('login');
    Volt::route('forgot-password', 'pages.auth.forgot-password')->name('password.request');
    Volt::route('reset-password/{token}', 'pages.auth.reset-password')->name('password.reset.volt');
});

Route::get('clear', function () {
    Artisan::call('optimize:clear');
    Artisan::call('cache:clear');
    Artisan::call('route:clear');
    Artisan::call('config:clear');
    Artisan::call('view:clear');

    Artisan::call('config:cache');
    Artisan::call('route:cache');
    Artisan::call('view:cache');

    return 'Caches cleared and rebuilt successfully.';
});

Route::middleware(['auth'])->group(function () {
    Route::post('/chatbot/ask', [ChatbotController::class, 'ask'])->name('chatbot.ask');
});
