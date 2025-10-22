<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlanController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
{
    $plans = Plan::latest()->paginate(10);

    // Decode products JSON for each plan
    $plans->getCollection()->transform(function ($plan) {
        if (is_string($plan->products)) {
            $decoded = json_decode($plan->products, true);
            $plan->products = $decoded ?: []; // decode or return empty array
        }
        return $plan;
    });

    return response()->json([
        'status' => 'success',
        'data' => $plans
    ]);
}



public function store(Request $request)
{
    $request->validate([
        'name' => 'required|string|max:255',
        'price' => 'required|numeric',
        'point_value' => 'required|integer',
        'products' => 'required|array',  // e.g. [{"name":"Cinnamon 750ml","quantity":3}]
        'products.*.name' => 'required|string',
        'products.*.quantity' => 'required|integer|min:1',
    ]);

    if (Plan::where('name', $request->name)->exists()) {
        return response()->json(['message' => 'Plan with this name already exists'], 400);
    }

    $plan = Plan::create([
        'name' => $request->name,
        'price' => $request->price,
        'point_value' => $request->point_value,
        'products' => json_encode($request->products), // Store products as JSON
    ]);

    return response()->json(['message' => 'Plan created successfully', 'data' => $plan], 201);
}



    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $plan = Plan::find($id);

        if (!$plan) {
            return response()->json(['message' => 'Plan not found'], 404);
        }

        return response()->json(['message' => 'Plan retrieved successfully', 'plan' => $plan], 200);
    }
    /**
     * Update the specified resource in storage.
     */
   public function update(Request $request, $id)
{
    $plan = Plan::find($id);

    if (!$plan) {
        return response()->json(['message' => 'Plan not found'], 404);
    }

    // Validate only fields that are sent
    $validated = $request->validate([
        'name' => 'sometimes|string|max:255',
        'price' => 'sometimes|numeric',
        'point_value' => 'sometimes|integer',
        'products' => 'sometimes|array',
        'products.*.name' => 'required_with:products|string',
        'products.*.quantity' => 'required_with:products|integer|min:1',
    ]);

    // Check for duplicate name (if name is provided)
    if (isset($validated['name']) && Plan::where('name', $validated['name'])->where('id', '!=', $id)->exists()) {
        return response()->json(['message' => 'Plan with this name already exists'], 400);
    }

    // Update plan details
    if (isset($validated['products'])) {
        $validated['products'] = json_encode($validated['products']);
    }

    $plan->update($validated);

    return response()->json([
        'message' => 'Plan updated successfully',
        'plan' => $plan
    ], 200);
}

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        $plan = Plan::find($id);

        if (!$plan) {
            return response()->json(['message' => 'Plan not found'], 404);
        }

        $plan->delete();

        return response()->json(['message' => 'Plan deleted successfully'], 200);
    }
}
