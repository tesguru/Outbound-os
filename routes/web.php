<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\GmailAccountController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\RecipientController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\CampaignJobController;
use Illuminate\Support\Facades\Route;

// ============================================================
// PUBLIC ROUTES
// ============================================================
Route::get('/', function () {
    return view('login');
})->name('login');

Route::get('/auth/google', [GoogleController::class, 'redirect'])->name('google.redirect');
Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('google.callback');
Route::get('/auth/logout', [GoogleController::class, 'logout'])->name('logout');

// ============================================================
// PROTECTED ROUTES
// ============================================================
Route::middleware('auth')->group(function () {

    // Dashboard (outbound + email verification summary)
    Route::get('/dashboard', [VerificationController::class, 'dashboard'])->name('dashboard');

    // ============================================================
    // EMAIL VERIFICATION (self-hosted Reacher)
    // ============================================================
    Route::get('/verify', [VerificationController::class, 'index'])->name('verification.verify');
    Route::post('/verify', [VerificationController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('verification.store');
    Route::get('/verification', [VerificationController::class, 'index'])->name('verification.index');

    Route::get('/batches', [VerificationController::class, 'batches'])->name('verification.batches');
    Route::get('/batches/{batch}/results', [VerificationController::class, 'results'])->name('verification.batches.results');
    Route::get('/batches/{batch}/emails', [VerificationController::class, 'copyEmails'])->name('verification.batches.emails');
    Route::post('/batches/{batch}/pause', [VerificationController::class, 'pause'])->name('verification.batches.pause');
    Route::post('/batches/{batch}/resume', [VerificationController::class, 'resume'])->name('verification.batches.resume');
    Route::post('/batches/{batch}/retry-unknown', [VerificationController::class, 'retryUnknown'])->name('verification.batches.retry-unknown');
    Route::get('/batches/{batch}/export', [VerificationController::class, 'export'])->name('verification.batches.export');
    Route::get('/batches/{batch}', [VerificationController::class, 'show'])->name('verification.batches.show');

    // Add Gmail Account
    Route::get('/auth/google/add-account', [GoogleController::class, 'redirectAccount'])->name('google.add-account');

    // Gmail Accounts
    Route::get('/gmail-accounts', [GmailAccountController::class, 'index'])->name('gmail-accounts.index');
    Route::get('/gmail-accounts/{id}/labels', [GmailAccountController::class, 'labels'])->name('gmail-accounts.labels');
    Route::delete('/gmail-accounts/{id}/labels', [GmailAccountController::class, 'deleteLabel'])->name('gmail-accounts.labels.delete');
    Route::delete('/gmail-accounts/{id}', [GmailAccountController::class, 'destroy'])->name('gmail-accounts.destroy');
    Route::post('/gmail-accounts/{id}/toggle', [GmailAccountController::class, 'toggleActive'])->name('gmail-accounts.toggle');
    Route::post('/gmail-accounts/{id}/limit', [GmailAccountController::class, 'updateLimit'])->name('gmail-accounts.limit');

    // Templates
    Route::get('/templates', [TemplateController::class, 'index'])->name('templates.index');
    Route::get('/templates/create', [TemplateController::class, 'create'])->name('templates.create');
    Route::post('/templates', [TemplateController::class, 'store'])->name('templates.store');
    Route::get('/templates/{id}/edit', [TemplateController::class, 'edit'])->name('templates.edit');
    Route::put('/templates/{id}', [TemplateController::class, 'update'])->name('templates.update');
    Route::delete('/templates/{id}', [TemplateController::class, 'destroy'])->name('templates.destroy');

    // Campaigns
    Route::get('/campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
    Route::get('/campaigns/create', [CampaignController::class, 'create'])->name('campaigns.create');
    Route::post('/campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
    Route::get('/campaigns/{id}', [CampaignController::class, 'show'])->name('campaigns.show');
    Route::delete('/campaigns/{id}', [CampaignController::class, 'destroy'])->name('campaigns.destroy');
    // Queue-driven campaign draft/follow-up generation
    Route::post('/campaigns/{id}/jobs/drafts', [CampaignJobController::class, 'dispatchDrafts'])->name('campaigns.jobs.drafts');
    Route::post('/campaigns/{id}/jobs/followups', [CampaignJobController::class, 'dispatchFollowups'])->name('campaigns.jobs.followups');
    Route::get('/campaigns/{id}/jobs/progress', [CampaignJobController::class, 'progress'])->name('campaigns.jobs.progress');

    // Legacy HTTP batch endpoints (kept for compatibility)
    Route::post('/campaigns/{id}/recipients/drafts-batch', [RecipientController::class, 'createDraftsBatch'])->name('campaigns.recipients.drafts-batch');
    Route::post('/campaigns/{id}/recipients/followups-batch', [RecipientController::class, 'createFollowupsBatch'])->name('campaigns.recipients.followups-batch');
    // Recipients
    Route::get('/campaigns/{id}/recipients/paste', [RecipientController::class, 'paste'])->name('campaigns.recipients.paste');
    Route::match(['get', 'post'], '/campaigns/{id}/recipients/analyse', [RecipientController::class, 'analyse'])->name('campaigns.recipients.analyse');
    Route::post('/campaigns/{id}/recipients/confirm', [RecipientController::class, 'confirm'])->name('campaigns.recipients.confirm');
    Route::post('/campaigns/{id}/recipients/drafts', [RecipientController::class, 'createDrafts'])->name('campaigns.recipients.drafts');
    Route::post('/campaigns/{id}/recipients/mark-sent', [RecipientController::class, 'markSent'])->name('campaigns.recipients.mark-sent');
    Route::post('/campaigns/{id}/recipients/mark-replied', [RecipientController::class, 'markReplied'])->name('campaigns.recipients.mark-replied');
    Route::post('/campaigns/{id}/recipients/followups', [RecipientController::class, 'createFollowups'])->name('campaigns.recipients.followups');

});