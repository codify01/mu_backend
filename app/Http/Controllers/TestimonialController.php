<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Testimonial;
use Illuminate\Support\Facades\Storage;

class TestimonialController extends Controller
{
    /**
     * Store a new testimonial
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'rating'    => 'required|integer|min:1|max:5',
            'comment'   => 'required|string',
            'image'     => 'nullable|file|mimes:jpeg,png,jpg|max:2048',
            'position' => 'required|string|max:255',
        ]);

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('testimonials', 'subdomain');
        }

        $testimonial = Testimonial::create($validated);

        // logActivity('Testimonial', 'Added Testimonial ID: ' . $testimonial->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Testimonial created successfully',
            'data' => $this->formatTestimonial($testimonial)
        ], 201);
    }

    /**
     * Get all testimonials (paginated)
     */
    public function index()
    {
        $testimonials = Testimonial::latest()->paginate(10);

        // logActivity('Testimonial', 'Fetched testimonials - Page: ' . $testimonials->currentPage());

        return response()->json([
            'status' => 'success',
            'data' => $testimonials
        ], 200);
    }

    /**
     * Show a single testimonial
     */
    public function show($id)
    {
        $testimonial = Testimonial::find($id);

        if (!$testimonial) {
            return response()->json(['message' => 'Testimonial not found'], 404);
        }

        // logActivity('Testimonial', 'Viewed Testimonial ID: ' . $testimonial->id);

        return response()->json([
            'status' => 'success',
            'data' => $this->formatTestimonial($testimonial)
        ], 200);
    }

    /**
     * Update a testimonial (partial update supported)
     */
    public function update(Request $request, $id)
    {
        $testimonial = Testimonial::find($id);

        if (!$testimonial) {
            return response()->json(['message' => 'Testimonial not found'], 404);
        }

        $validated = $request->validate([
            'full_name' => 'sometimes|string|max:255',
            'rating'    => 'sometimes|integer|min:1|max:5',
            'comment'   => 'sometimes|string',
            'image'     => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
        ]);

        if ($request->hasFile('image')) {
            if ($testimonial->image && Storage::disk('subdomain')->exists($testimonial->image)) {
                Storage::disk('subdomain')->delete($testimonial->image);
            }
            $validated['image'] = $request->file('image')->store('testimonials', 'subdomain');
        }

        $testimonial->update($validated);

        // logActivity('Testimonial', 'Updated Testimonial ID: ' . $testimonial->id);

        return response()->json([
            'status' => 'success',
            'message' => 'Testimonial updated successfully',
            'data' => $this->formatTestimonial($testimonial)
        ], 200);
    }

    /**
     * Delete a testimonial
     */
    public function destroy($id)
    {
        $testimonial = Testimonial::find($id);

        if (!$testimonial) {
            return response()->json(['message' => 'Testimonial not found'], 404);
        }

        if ($testimonial->image && Storage::disk('subdomain')->exists($testimonial->image)) {
            Storage::disk('subdomain')->delete($testimonial->image);
        }

        $testimonial->delete();

        // logActivity('Testimonial', 'Deleted Testimonial ID: ' . $id);

        return response()->json(['message' => 'Testimonial deleted successfully'], 200);
    }

    /**
     * Format testimonial data with full image URL
     */
    private function formatTestimonial($testimonial)
    {
        return [
            'id' => $testimonial->id,
            'full_name' => $testimonial->full_name,
            'rating' => $testimonial->rating,
            'comment' => $testimonial->comment,
            'image_url' => $testimonial->image ? config('app.images_url') . '/' . $testimonial->image : null,
            'created_at' => $testimonial->created_at,
            'updated_at' => $testimonial->updated_at
        ];
    }
}