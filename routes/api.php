<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\DentistController;
use App\Http\Controllers\Api\MedicalRecordController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\RestrictionController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\SpecialtyController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('auth:api')->group(function (): void {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
    });
});

Route::get('specialties', [SpecialtyController::class, 'index']);
Route::get('specialties/{specialty}', [SpecialtyController::class, 'show'])->whereNumber('specialty');
Route::get('dentists', [DentistController::class, 'index']);
Route::get('dentists/{dentist}', [DentistController::class, 'show'])->whereNumber('dentist');
Route::get('dentists/{dentist}/availability', [AvailabilityController::class, 'show'])->whereNumber('dentist');

Route::middleware(['auth:api', 'active'])->group(function (): void {
    Route::get('users', [UserController::class, 'index']);
    Route::post('users', [UserController::class, 'store']);
    Route::get('users/{user}', [UserController::class, 'show'])->whereNumber('user');
    Route::patch('users/{user}', [UserController::class, 'update'])->whereNumber('user');
    Route::patch('users/{user}/active', [UserController::class, 'setActive'])->whereNumber('user');
    Route::delete('users/{user}', [UserController::class, 'destroy'])->whereNumber('user');

    Route::get('roles', [RoleController::class, 'index']);
    Route::post('roles', [RoleController::class, 'store']);
    Route::put('roles/{role}/permissions', [RoleController::class, 'assignPermissions'])->whereNumber('role');
    Route::post('roles/{role}/permissions/{permission}', [RoleController::class, 'grantPermission'])
        ->whereNumber(['role', 'permission']);
    Route::delete('roles/{role}/permissions/{permission}', [RoleController::class, 'revokePermission'])
        ->whereNumber(['role', 'permission']);
    Route::put('users/{user}/roles', [RoleController::class, 'assignUserRoles'])->whereNumber('user');
    Route::delete('users/{user}/roles/{role}', [RoleController::class, 'removeUserRole'])
        ->whereNumber(['user', 'role']);
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->whereNumber('role');

    Route::get('permissions', [PermissionController::class, 'index']);
    Route::post('permissions', [PermissionController::class, 'store']);
    Route::delete('permissions/{permission}', [PermissionController::class, 'destroy'])->whereNumber('permission');

    Route::post('specialties', [SpecialtyController::class, 'store']);
    Route::put('specialties/{specialty}', [SpecialtyController::class, 'update'])->whereNumber('specialty');
    Route::delete('specialties/{specialty}', [SpecialtyController::class, 'destroy'])->whereNumber('specialty');

    Route::post('dentists', [DentistController::class, 'store']);
    Route::put('dentists/{dentist}', [DentistController::class, 'update'])->whereNumber('dentist');
    Route::delete('dentists/{dentist}', [DentistController::class, 'destroy'])->whereNumber('dentist');
    Route::get('dentists/{dentist}/schedules', [ScheduleController::class, 'index'])->whereNumber('dentist');
    Route::post('dentists/{dentist}/schedules', [ScheduleController::class, 'store'])->whereNumber('dentist');
    Route::put('dentists/{dentist}/schedules/{schedule}', [ScheduleController::class, 'update'])
        ->whereNumber(['dentist', 'schedule']);
    Route::delete('dentists/{dentist}/schedules/{schedule}', [ScheduleController::class, 'destroy'])
        ->whereNumber(['dentist', 'schedule']);

    Route::get('appointments', [AppointmentController::class, 'index']);
    Route::post('appointments', [AppointmentController::class, 'store']);
    Route::get('appointments/{appointment}', [AppointmentController::class, 'show'])->whereNumber('appointment');
    Route::patch('appointments/{appointment}/status', [AppointmentController::class, 'transition'])->whereNumber('appointment');
    Route::delete('appointments/{appointment}', [AppointmentController::class, 'destroy'])->whereNumber('appointment');

    Route::post('medical-records', [MedicalRecordController::class, 'store']);
    Route::get('medical-records/{medicalRecord}', [MedicalRecordController::class, 'show'])->whereNumber('medicalRecord');
    Route::put('medical-records/{medicalRecord}', [MedicalRecordController::class, 'update'])->whereNumber('medicalRecord');
    Route::post('patients/{patient}/restrictions/{restriction}/lift', [RestrictionController::class, 'lift'])
        ->whereNumber(['patient', 'restriction']);
});
