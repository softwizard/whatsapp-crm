<?php

use App\Http\Controllers\Admin\WorkspaceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// One webhook URL for every workspace (set it once in your Meta app dashboard).
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify']);
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive']);

Route::view('/privacy', 'legal.privacy')->name('privacy');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'workspace'])->group(function () {
    Route::redirect('/', '/inbox');
    Route::get('/inbox', [InboxController::class, 'index'])->name('inbox');

    Route::get('/contacts/import', [ContactController::class, 'importForm'])->name('contacts.import');
    Route::post('/contacts/import', [ContactController::class, 'import']);
    Route::get('/contacts/export', [ContactController::class, 'export'])->name('contacts.export');
    Route::resource('contacts', ContactController::class);
    Route::post('/contacts/{contact}/opt-in', [ContactController::class, 'recordOptIn'])->name('contacts.opt-in');
    Route::post('/contacts/{contact}/messages', [MessageController::class, 'store'])->name('messages.store');
    Route::get('/contacts/{contact}/poll', [MessageController::class, 'poll'])->name('messages.poll');
    Route::get('/messages/{message}/file', [MessageController::class, 'file'])->name('messages.file');

    Route::get('/templates', [TemplateController::class, 'index'])->name('templates.index');
    Route::middleware('workspace.admin')->group(function () {
        Route::get('/templates/create', [TemplateController::class, 'create'])->name('templates.create');
        Route::post('/templates', [TemplateController::class, 'store'])->name('templates.store');
        Route::post('/templates/sync', [TemplateController::class, 'sync'])->name('templates.sync');
    });

    Route::get('/campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
    Route::get('/campaigns/create', [CampaignController::class, 'create'])->name('campaigns.create');
    Route::post('/campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
    Route::get('/campaigns/{campaign}', [CampaignController::class, 'show'])->name('campaigns.show');
    Route::post('/campaigns/{campaign}/pause', [CampaignController::class, 'pause'])->name('campaigns.pause');
    Route::post('/campaigns/{campaign}/resume', [CampaignController::class, 'resume'])->name('campaigns.resume');
    Route::post('/campaigns/{campaign}/retry', [CampaignController::class, 'retryFailed'])->name('campaigns.retry');

    Route::middleware('workspace.admin')->group(function () {
        Route::get('/settings', [SettingsController::class, 'show'])->name('settings');
        Route::put('/settings', [SettingsController::class, 'update']);
        Route::post('/settings/whatsapp', [SettingsController::class, 'connectWhatsApp'])->name('settings.whatsapp');
        Route::post('/settings/users', [SettingsController::class, 'addUser'])->name('settings.users.store');
        Route::delete('/settings/users/{user}', [SettingsController::class, 'removeUser'])->name('settings.users.destroy');
    });
});

Route::middleware(['auth', 'super-admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('/workspaces/{workspace}/toggle', [WorkspaceController::class, 'toggle'])->name('workspaces.toggle');
});
