<?php


use App\Http\Controllers\LabelQrController;
use App\Http\Controllers\FarmasomaBuyerLinkRequestController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\App;

/*Definimos todas las rutas del uruario en comun */
/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth', 'active.user'])->prefix('mi-cuenta/vinculos-farmasoma')->name('profile.farmasoma-links.')->group(function () {
    Route::get('/', [FarmasomaBuyerLinkRequestController::class, 'index'])->name('index');
    Route::post('/{linkRequest}', [FarmasomaBuyerLinkRequestController::class, 'decide'])
        ->whereUuid('linkRequest')->middleware('throttle:20,1')->name('decide');
});

Route::get('/admin/manuales-clinicos/{source}/documento', \App\Http\Controllers\Admin\ClinicalManualFileController::class)
    ->middleware(['auth', 'active.user', 'role:Super Admin'])->name('admin.clinical-manuals.document');

Route::get('/aviso-de-privacidad', function () {
    return view('aviso-de-privacidad');
});

Route::get('/mobile/hospital/mixture-request/{token}', [\App\Http\Controllers\Api\Mobile\MobileHospitalMixtureAccessController::class, 'open'])
    ->where('token', '[A-Za-z0-9]{64}')
    ->middleware(['signed:relative', 'throttle:20,1'])
    ->name('mobile.hospital.mixture-request.open');


// Route::middleware([
//     'auth:sanctum',
//     config('jetstream.auth_session'),
//     'verified',
// ])->group(function () {
//     Route::get('/dashboard', function () {
//         return view('dashboard');
//     })->name('dashboard');
// });

Route::get('/pdf', function () {
    $pdf = App::make('dompdf.wrapper');
    $pdf->loadHTML('<h1>Hola PDF</h1>');

    return $pdf->stream();
});

Route::middleware('signed')->group(function () {
    Route::get('/qr/oncologicos/mezclas/{mezcla}', [LabelQrController::class, 'showOnco'])
        ->name('qr.oncologicos.mezclas.show');

    Route::get('/qr/nutricionales/solicitudes/{solicitud}', [LabelQrController::class, 'showNutri'])
        ->name('qr.nutricionales.solicitudes.show');
});
