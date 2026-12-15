<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\Drivers;
use Illuminate\Http\Request;
use App\Events\RequestCreated;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;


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
        'phone'          => 'required|string|unique:drivers,phone',
        'license_number' => 'nullable|string',
        'id_number'      => 'nullable|string',
        'image'          => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
    ]);

    // Handle S3 Upload
    if ($request->hasFile('image')) {

        // Store file in S3 and get path
        $filePath = $request->file('image')->store('driver-images', 's3');

        // Make file publicly accessible (if needed)
        Storage::disk('s3')->setVisibility($filePath, 'public');

        // Save ONLY path
        $validatedData['image'] = $filePath;
    }

    $driver = Drivers::create($validatedData);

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
        'phone'          => 'sometimes|string|unique:drivers,phone,' . $id,
        'license_number' => 'nullable|string',
        'id_number'      => 'nullable|string',
        'image'          => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048'
    ]);

    // If new image uploaded
    if ($request->hasFile('image')) {

        // 🔥 Delete old image from S3 if exists
        if ($driver->image && Storage::disk('s3')->exists($driver->image)) {
            Storage::disk('s3')->delete($driver->image);
        }

        // Store new image
        $filePath = $request->file('image')->storePublicly('driver-images', 's3');

        // Save only the path
        $validatedData['image'] = $filePath;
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

}
