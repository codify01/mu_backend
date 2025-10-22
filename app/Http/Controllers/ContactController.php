<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Contact;

class ContactController extends Controller
{
     public function index()
    {
        // logActivity('Viewed Contact List', 'User viewed the list of contacts.');
       
        return Contact::latest()->paginate(20);
    }


    public function store(Request $request)
    {
        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name'  => 'required|string|max:255',
            'phone'      => 'required|string|max:20',
            'email'      => 'required|email|max:255',
            'message'    => 'required|string'
        ]);

        // logActivity('New Contact Message', 'From: ' . $validated['first_name'] . ' ' . $validated['last_name']);
        return Contact::create($validated);
    }


        public function show($id)
    {
    $contact = Contact::find($id);

    if (!$contact) {
        return response()->json(['message' => 'Contact not found'], 404);
    }
    
    // logActivity('Viewed a Contact Message', 'Contact Name: ' . $contact->first_name . ' ' . $contact->last_name);

    return response()->json($contact);
    }


        public function destroy($id)
    {
        $contact = Contact::find($id);

        if (!$contact) {
            return response()->json(['message' => 'Contact not found'], 404);
        }

        $contact->delete();

        // logActivity('Deleted a Contact Message', 'Contact Name: ' . $contact->first_name . ' ' . $contact->last_name);

        return response()->json(['message' => 'Deleted successfully']);
    }


}
