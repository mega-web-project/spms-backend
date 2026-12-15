<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\Drivers;
use App\Support\PrivatePhoto;
use Illuminate\Http\Request;
use App\Events\RequestCreated;
use App\Http\Controllers\Controller;


class DriversController extends Controller
{
    //
    public function index()
    {
        //
        $drivers = Drivers::all();
        return response()->json($drivers, 200);
    }

    //function to create a driver


public function store(Request $request)
{
    $validatedData = $request->validate([
        'full_name'      => 'required|string',
        'phone'          => 'required|string',
        'license_number' => 'nullable|string',
        'id_number'      => 'nullable|string',
        'image'          => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        'is_company_driver' => 'sometimes|boolean',
    ]);

    // Only logistics and admins choose which drivers are the company's
    if (! $request->user()->canManageFleet()) {
        unset($validatedData['is_company_driver']);
    }

    $driver = Drivers::withTrashed()->samePerson($validatedData['full_name'], $validatedData['phone'])->first();

    if ($driver && ! $driver->trashed()) {
        return $this->alreadyRegistered();
    }

    if ($request->hasFile('image')) {
        $validatedData['image'] = PrivatePhoto::store($request->file('image'), 'driver-images');
    }

    if ($driver) {
        // Registered before and then deleted: bring the record and its history back
        $driver->fill($validatedData)->restore();
    } else {
        $driver = Drivers::create($validatedData);
    }

    return response()->json($driver, 201);
}



    public function show($id)
    {
        $driver = Drivers::findOrFail($id);
        return response()->json($driver, 200);
    }

public function update(Request $request, $id)
{
    $driver = Drivers::findOrFail($id);

    $validatedData = $request->validate([
        'full_name'      => 'sometimes|string',
        'phone'          => 'sometimes|string',
        'license_number' => 'nullable|string',
        'id_number'      => 'nullable|string',
        'image'          => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        'is_company_driver' => 'sometimes|boolean',
    ]);

    if (! $request->user()->canManageFleet()) {
        unset($validatedData['is_company_driver']);
    }

    $isTaken = Drivers::samePerson(
        $validatedData['full_name'] ?? $driver->full_name,
        $validatedData['phone'] ?? $driver->phone
    )->whereKeyNot($driver->id)->exists();

    if ($isTaken) {
        return $this->alreadyRegistered();
    }

    if ($request->hasFile('image')) {
        $oldImage = $driver->image;
        $validatedData['image'] = PrivatePhoto::store($request->file('image'), 'driver-images') ?? $oldImage;

        if ($validatedData['image'] !== $oldImage) {
            PrivatePhoto::delete($oldImage);
        }
    }

    $driver->update($validatedData);

    return response()->json($driver->fresh(), 200);
}

    public function destroy($id)
{
    // Finds the single driver by ID or triggers a 404
    $driver = Drivers::findOrFail($id);
    
    $driver->delete();

    return response()->json([
        'message' => "Driver with ID $id has been removed"
    ], 200);
}

    private function alreadyRegistered()
    {
        return response()->json([
            'message' => 'A driver with this name and phone number is already registered.',
        ], 422);
    }

}
