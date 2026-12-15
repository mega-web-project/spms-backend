<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Events\RequestCreated;
use App\Models\Vehicles;
use App\Models\Drivers;
use App\Support\PrivatePhoto;
use Illuminate\Validation\Rule;

class VehiclesController extends Controller
{
    //fuction to list all vehicles
    public function index()
    {
        $vehicles = Vehicles::with('driver')->get();
        return response()->json($vehicles, 200);
    }





public function store(Request $request)
{
    $validatedData = $request->validate([
        'driver_id'     => 'nullable|integer|exists:drivers,id',
        'image'         => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        'plate_number'  => ['required', 'string', Rule::unique('vehicles', 'plate_number')->withoutTrashed()],
        'vehicle_type'  => 'required|string',
        'make'          => 'required|string',
        'model'         => 'required|string',
        'color'         => 'required|string',
        'company'       => 'required|string', // the table requires it
        'is_company_vehicle' => 'sometimes|boolean',
    ]);

    // Only logistics and admins choose which vehicles are the company's
    if (! $request->user()->canManageFleet()) {
        unset($validatedData['is_company_vehicle']);
    }

    if ($request->hasFile('image')) {
        $validatedData['image'] = PrivatePhoto::store($request->file('image'), 'vehicles-images');
    }

    $vehicle = Vehicles::onlyTrashed()->where('plate_number', $validatedData['plate_number'])->first();

    if ($vehicle) {
        // Registered before and then deleted: bring the record and its history back
        $vehicle->fill($validatedData)->restore();
    } else {
        $vehicle = Vehicles::create($validatedData);
    }

    return response()->json($vehicle, 201);
}



    //function to show a vehicle
    public function show($id)
    {
        $vehicle = Vehicles::findOrFail($id);
        return response()->json($vehicle, 200);
    }

public function update(Request $request, $id)
{
    $vehicle = Vehicles::findOrFail($id);

    $validatedData = $request->validate([
        'driver_id'    => 'nullable|integer|exists:drivers,id',
        'image'        => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        'plate_number' => 'sometimes|required|string|unique:vehicles,plate_number,' . $id,
        'vehicle_type' => 'sometimes|required|string',
        'make'         => 'sometimes|required|string',
        'model'        => 'sometimes|required|string',
        'color'        => 'sometimes|required|string',
        'company'      => 'nullable|string',
        'is_company_vehicle' => 'sometimes|boolean',
    ]);

    if (! $request->user()->canManageFleet()) {
        unset($validatedData['is_company_vehicle']);
    }

    if ($request->hasFile('image')) {
        $oldImage = $vehicle->image;
        $validatedData['image'] = PrivatePhoto::store($request->file('image'), 'vehicle-images') ?? $oldImage;

        if ($validatedData['image'] !== $oldImage) {
            PrivatePhoto::delete($oldImage);
        }
    }

    $vehicle->update($validatedData);

    return response()->json($vehicle->fresh(), 200);
}


    //function to delete a vehicle
    public function destroy($id)
    {
        $vehicle = Vehicles::findOrFail($id);
        $vehicle->delete();
        return response()->json(['message' => 'Vehicle has been deleted'], 200);
    }
}