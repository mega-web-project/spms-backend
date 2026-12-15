<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Events\RequestCreated;
use App\Models\Vehicles;
use App\Models\Drivers;
use Illuminate\Support\Facades\Storage;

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
        'plate_number'  => 'required|string|unique:vehicles,plate_number',
        'vehicle_type'  => 'required|string',
        'make'          => 'required|string',
        'model'         => 'required|string',
        'color'         => 'required|string',
        'company'       => 'nullable|string',
    ]);

       // Handle S3 Upload
    if ($request->hasFile('image')) {

        // Store file in S3 and get path
        $filePath = $request->file('image')->store('vehicles-images', 's3');

        // Make file publicly accessible (if needed)
        Storage::disk('s3')->setVisibility($filePath, 'public');

        // Save ONLY path
        $validatedData['image'] = $filePath;
    }
    $vehicle = Vehicles::create($validatedData);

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
        'image'        => 'somtimes|image|mimes:jpg,jpeg,png,webp|max:2048',
        'plate_number' => 'sometimes|required|string|unique:vehicles,plate_number,' . $id,
        'vehicle_type' => 'sometimes|required|string',
        'make'         => 'sometimes|required|string',
        'model'        => 'sometimes|required|string',
        'color'        => 'sometimes|required|string',
        'company'      => 'nullable|string',
    ]);

    if ($request->hasFile('image')) {

        if ($vehicle->image && Storage::disk('s3')->exists($vehicle->image)) {
            Storage::disk('s3')->delete($vehicle->image);
        }

        $filePath = $request->file('image')->store('vehicle-images', 's3');

        Storage::disk('s3')->setVisibility($filePath, 'public');

        $validatedData['image'] = $filePath;
    }

    $vehicle->update($validatedData);

    $vehicle = $vehicle->fresh();
    $vehicle->image_url = $vehicle->image
        ? Storage::disk('s3')->url($vehicle->image)
        : null;

    return response()->json($vehicle, 200);
}


    //function to delete a vehicle
    public function destroy($id)
    {
        $vehicle = Vehicles::findOrFail($id);
        $vehicle->delete();
        return response()->json(['message' => 'Vehicle has been deleted'], 200);
    }
}