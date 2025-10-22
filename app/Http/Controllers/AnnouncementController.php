<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AnnouncementController extends Controller
{
    public function index()
    {
        $announcements = Announcement::latest()->paginate(5);

        // logActivity('Announcements', 'User successfully viewed announcements');

        return response()->json([
            'status' => 'success',
            'data' => $announcements
        ], 200);
    }

    public function todayAnnouncements()
    {
        $today = Carbon::today()->toDateString();

        $announcements = Announcement::whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->get();

        if ($announcements->isEmpty()) {
            return response()->json([
                'status' => 'empty',
                'message' => 'No announcements for today'
            ], 200); // Changed from 204 to 200 for message visibility
        }

        // logActivity('Announcements', "Fetched today's announcements: $today");

        return response()->json([
            'status' => 'success',
            'data' => $announcements
        ], 200);
    }

    public function show($id)
    {
        $announcement = Announcement::find($id);

        if (!$announcement) {
            return response()->json(['message' => 'Announcement not found'], 404);
        }

        // logActivity('Announcements', 'User successfully viewed an announcement');

        return response()->json([
            'status' => 'success',
            'data' => $announcement
        ], 200);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'message' => 'required|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('announcements', 'subdomain');
        }

        $announcement = Announcement::create($validated);

        // logActivity('Announcements', 'User successfully created an announcement');

        return response()->json([
            'status' => 'success',
            'message' => 'Announcement created successfully',
            'data' => $announcement
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $announcement = Announcement::find($id);

        if (!$announcement) {
            return response()->json(['message' => 'Announcement not found'], 404);
        }

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'message' => 'sometimes|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'start_date' => 'sometimes|date',
            'end_date' => 'sometimes|date|after_or_equal:start_date',
        ]);

        // Handle image replacement
        if ($request->hasFile('image')) {
            if ($announcement->image && Storage::disk('subdomain')->exists($announcement->image)) {
                Storage::disk('subdomain')->delete($announcement->image);
            }
            $validated['image'] = $request->file('image')->store('announcements', 'subdomain');
        }

        $announcement->update($validated);

        // logActivity('Announcements', 'User successfully updated an announcement');

        return response()->json([
            'status' => 'success',
            'message' => 'Announcement updated successfully',
            'data' => $announcement
        ], 200);
    }

    public function destroy($id)
    {
        $announcement = Announcement::find($id);

        if (!$announcement) {
            return response()->json(['message' => 'Announcement not found'], 404);
        }

        if ($announcement->image && Storage::disk('subdomain')->exists($announcement->image)) {
            Storage::disk('subdomain')->delete($announcement->image);
        }

        $announcement->delete();

        // logActivity('Announcements', 'User successfully deleted an announcement');

        return response()->json(['message' => 'Announcement deleted successfully'], 200);
    }

}
