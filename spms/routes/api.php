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
use App\Http\Controllers\Api\V1\Logistics\SettingsController;
use App\Http\Controllers\Api\V1\Logistics\VehicleMovementController;

Route::prefix('v1/auth')->middleware('guest:sanctum')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
});

// Open to everyone: a reset link must also work in a browser that is still signed in
Route::prefix('v1/auth')->middleware('throttle:10,1')->group(function () {
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
});

Route::prefix('v1/auth')->middleware(['auth:sanctum', 'active', 'throttle:10,1'])->group(function () {
    Route::post('/change-password', [AuthController::class, 'changePassword']);
});

Route::prefix('v1/profile')->middleware('auth:sanctum')->group(function () {

});

// Any signed-in user can log out
Route::prefix('v1/admin')->middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
});

Route::prefix('v1/admin')->middleware(['auth:sanctum', 'active', 'role:admin'])->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::get('/users', [AuthController::class, 'index']);
    Route::put('/update/users/{id}', [AuthController::class, 'update']);
    Route::post('/activate-or-deactivate/{id}', [AuthController::class, 'activateOrdeactivate']);

});

Route::prefix('v1/inspection')->group(function () {
    Route::get('/scan/{location}', [InspectionController::class, 'scan']);
});

// Same roles as the pages that use these (nonSafetyRoles in the frontend's App.tsx)
Route::prefix('v1/security')->middleware(['auth:sanctum', 'active', 'role:admin,supervisor,security,warehouse'])->group(function () {
    Route::prefix('visitors')->group(function () {
        Route::post('/check-in', [VisitorCheckController::class, 'checkIn']);
        Route::post('/check-out/{visitId}', [VisitorCheckController::class, 'checkOut']);
        Route::get('/getchecked', [VisitorCheckController::class, 'getCheckedInVisitors']);
        
    });
    Route::prefix('vehicles')->group(function () {
        Route::post('/check-in', [VehicleCheckController::class, 'checkIn']);
        Route::post('/check-out/{visitId}', [VehicleCheckController::class, 'checkOut']);
        // Route::get('/getchecked', [VehicleCheckController::class, 'getCheckedInVehicles']);
        Route::get('/checker', [VehicleCheckController::class, 'getCheckedInVehicles']);
        Route::get('/get/vehicles', [VehicleCheckController::class, 'getAllCheckinVehicles']);
    });
    Route::get('/check-out/history', [CheckOutHistoryController::class, 'history']);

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

    Route::get('goods', [WaybillController::class, 'index']);
        Route::post('goods', [WaybillController::class, 'store']);
        Route::get('goods/{id}', [WaybillController::class, 'show']);
        Route::post('goods/verify', [WaybillController::class, 'verify']);
        Route::delete('goods/items/{id}', [WaybillController::class, 'destroyItem']);
    });

// The vehicle and driver lists are also open to logistics (registrationRoles in App.tsx)
Route::prefix('v1/security')->middleware(['auth:sanctum', 'active', 'role:admin,supervisor,security,warehouse,logistics'])->group(function () {
    Route::prefix('vehicles')->group(function () {
        Route::post('/', [VehiclesController::class, 'store']);
        Route::get('/', [VehiclesController::class, 'index']);
        Route::get('/{id}', [VehiclesController::class, 'show']);
        Route::put('/{id}', [VehiclesController::class, 'update']);
        Route::delete('/{id}', [VehiclesController::class, 'destroy']);
    });

    Route::prefix('drivers')->group(function () {
        Route::post('/', [DriversController::class, 'store']);
        Route::get('/', [DriversController::class, 'index']);
        Route::get('/{id}', [DriversController::class, 'show']);
        Route::put('/{id}', [DriversController::class, 'update']);
        Route::delete('/{id}', [DriversController::class, 'destroy']);
    });
});

// Anyone can ask for a vehicle, without signing in. The limit is in AppServiceProvider.
Route::post('v1/vehicle-requests', [VehicleMovementController::class, 'submitRequest'])->middleware('throttle:vehicle-requests');

// And follow it with the chit number, also without signing in
Route::get('v1/vehicle-requests/track', [VehicleMovementController::class, 'track'])->middleware('throttle:track-request');

// How to reach logistics, for the front page
Route::get('v1/logistics/contact', [SettingsController::class, 'contact'])->middleware('throttle:60,1');

Route::prefix('v1/logistics/settings')
    ->middleware(['auth:sanctum', 'active', 'role:logistics'])
    ->controller(SettingsController::class)
    ->group(function () {
        Route::get('/', 'show');
        Route::put('/', 'update');
    });

// Vehicle Movement Chits (movementRoles in App.tsx)
Route::prefix('v1/vehicle-movements')
    ->middleware(['auth:sanctum', 'active'])
    ->controller(VehicleMovementController::class)
    ->whereNumber('id')
    ->group(function () {
        Route::middleware('role:admin,logistics')->group(function () {
            Route::post('/', 'store');
            Route::get('/options', 'options');
            Route::patch('/{id}/approve', 'approve');
            Route::patch('/{id}/decline', 'decline');
            Route::patch('/{id}/cancel', 'cancel');
        });

        // The gate only gets authorised trips: see visibleTo() in the controller
        Route::middleware('role:admin,supervisor,security,logistics')->group(function () {
            Route::get('/', 'index');
            Route::get('/{id}', 'show');
            Route::patch('/{id}/depart', 'depart');
            Route::patch('/{id}/return', 'returned');
        });
    });

// Inspections are also open to safety officers (inspectionRoles in App.tsx)
Route::prefix('v1/security/inspection')->middleware(['auth:sanctum', 'active', 'role:admin,supervisor,security,warehouse,safety_officer'])->group(function () {
    Route::get('/history', [InspectionController::class, 'history']);
    Route::get('/locations', [InspectionController::class, 'locations']);
    Route::post('/locations', [InspectionController::class, 'storeLocation']);
    Route::get('/locations/{location}/qr', [InspectionController::class, 'qr']);
    Route::get('/scan/{location}', [InspectionController::class, 'scan']);
    Route::post('/scan/{location}', [InspectionController::class, 'submit']);
});



Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware(['auth:sanctum', 'active']);

Route::post('/test-request', [TestController::class, 'store']);
