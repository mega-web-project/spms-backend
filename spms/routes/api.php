<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\TestController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Admin\VisitController;
use App\Http\Controllers\Api\V1\Admin\DriversController;
use App\Http\Controllers\Api\V1\Admin\VisitorController;
use App\Http\Controllers\Api\V1\Admin\VehiclesController;
use App\Http\Controllers\Api\V1\Security\ReportController;
use App\Http\Controllers\Api\V1\Security\WaybillController;
use App\Http\Controllers\Api\V1\Security\VisitorCheckController;
use App\Http\Controllers\Api\V1\Security\VehicleCheckController;
use App\Http\Controllers\Api\V1\Security\CheckOutHistoryController;
use App\Http\Controllers\Api\V1\Security\AlertsController;
use App\Http\Controllers\Api\V1\Security\InspectionController;

Route::prefix('v1/auth')->middleware('guest:sanctum')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);
});

Route::prefix('v1/profile')->middleware('auth:sanctum')->group(function () {

});

Route::prefix('v1/admin')->middleware('auth:sanctum')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/users', [AuthController::class, 'index']);
    Route::put('/update/users/{id}', [AuthController::class, 'update']);
    Route::post('/activate-or-deactivate/{id}', [AuthController::class, 'activateOrdeactivate']);

});

Route::prefix('v1/inspection')->group(function () {
    Route::get('/scan/{location}', [InspectionController::class, 'scan']);
});

Route::prefix('v1/security')->middleware('auth:sanctum')->group(function () {
    Route::prefix('visitors')->group(function () {
        Route::post('/check-in', [VisitorCheckController::class, 'checkIn']);
        Route::post('/check-out/{visitId}', [VisitorCheckController::class, 'checkOut']);
        Route::get('/getchecked', [VisitorCheckController::class, 'getCheckedInVisitors']);
        
    });
    Route::prefix('vehicles')->group(function () {
        Route::post('/check-in', [VehicleCheckController::class, 'checkIn']);
        Route::post('/check-out/{visitId}', [VehicleCheckController::class, 'checkOut']);
        // Route::get('/getchecked', [VehicleCheckController::class, 'getCheckedInVehicles']);
        Route::post('/', [VehiclesController::class, 'store']);
        Route::get('/', [VehiclesController::class, 'index']);
        Route::get('/checker', [VehicleCheckController::class, 'getCheckedInVehicles']);
        Route::get('/{id}', [VehiclesController::class, 'show']);
        Route::put('/{id}', [VehiclesController::class, 'update']);
        Route::delete('/{id}', [VehiclesController::class, 'destroy']);
        Route::get('/get/vehicles', [VehicleCheckController::class, 'getAllCheckinVehicles']);
    });
    Route::get('/check-out/history', [CheckOutHistoryController::class, 'history']);

    Route::prefix('drivers')->group(function () {
        Route::post('/', [DriversController::class, 'store']);
        Route::get('/', [DriversController::class, 'index']);
        Route::get('/{id}', [DriversController::class, 'show']);
        Route::put('/{id}', [DriversController::class, 'update']);
        Route::delete('/{id}', [DriversController::class, 'destroy']);
    });

    Route::prefix('visitors')->controller(VisitorController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
    });

    Route::prefix('reports')->controller(ReportController::class)->group(function () {
        Route::get('/statistics', 'getStatistics');
    });

    Route::prefix('alerts')->group(function () {
        Route::get('/', [AlertsController::class, 'index']);
        Route::post('/', [AlertsController::class, 'store']);
        Route::patch('/{id}/resolve', [AlertsController::class, 'resolve']);
    });
    Route::get('/system-logs', [AlertsController::class, 'systemLogs']);

    Route::prefix('inspection')->group(function () {
        Route::get('/history', [InspectionController::class, 'history']);
        Route::get('/locations', [InspectionController::class, 'locations']);
        Route::post('/locations', [InspectionController::class, 'storeLocation']);
        Route::get('/locations/{location}/qr', [InspectionController::class, 'qr']);
        Route::get('/scan/{location}', [InspectionController::class, 'scan']);
        Route::post('/scan/{location}', [InspectionController::class, 'submit']);
    });

    Route::get('goods', [WaybillController::class, 'index']);
        Route::post('goods', [WaybillController::class, 'store']);
        Route::get('goods/{id}', [WaybillController::class, 'show']);
        Route::post('goods/verify', [WaybillController::class, 'verify']);
        Route::delete('goods/items/{id}', [WaybillController::class, 'destroyItem']);
    });



Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/test-request', [TestController::class, 'store']);
