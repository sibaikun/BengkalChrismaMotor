<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\KategoriController;
use App\Http\Controllers\BarangController;
use App\Http\Controllers\ServisController;
use App\Http\Controllers\NotaController;
use App\Http\Controllers\BayarController;   // baru

// Redirect root ke login
Route::get('/', fn() => redirect()->route('login'));

// Auth
Route::middleware('guest')->group(function () {
    Route::get('/login',  [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Webhook Midtrans: di LUAR auth karena dipanggil oleh server Midtrans
Route::post('/midtrans/notification', [BayarController::class, 'notifikasi']);   // baru

// Semua route butuh login
Route::middleware('auth')->group(function () {

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Kategori
    Route::resource('kategori', KategoriController::class);

    // Barang / Inventori — custom route HARUS di atas resource
    Route::get('/barang/ringkasan-harga', [BarangController::class, 'ringkasanHarga'])->name('barang.ringkasan');
    Route::resource('barang', BarangController::class);

    // Servis
    Route::resource('servis', ServisController::class)->parameters(['servis' => 'servis']);

    // Nota
    Route::controller(NotaController::class)->prefix('nota')->name('nota.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/buat', 'create')->name('create');
        Route::post('/preview', 'preview')->name('preview');
        Route::post('/simpan', 'store')->name('store');
        Route::get('/{nota}', 'show')->name('show');
        Route::get('/{nota}/cetak', 'cetak')->name('cetak');
        Route::patch('/{nota}/void', 'void')->name('void');
    });

    // Pembayaran (Cash / TF)   // baru
    Route::post('/nota/{nota}/bayar', [BayarController::class, 'store'])->name('bayar.store');
    Route::post('/bayar/{bayar}/lunas', [BayarController::class, 'tandaiLunas'])->name('bayar.lunas');
    Route::get('/bayar/{bayar}/selesai', [BayarController::class, 'selesai'])->name('bayar.selesai');

});