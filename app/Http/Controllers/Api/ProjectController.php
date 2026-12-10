<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    // Get all projects belonging to the authenticated user
    public function index(Request $request)
    {
        $projects = $request->user()
            ->projects()
            ->withCount('tasks')
            ->latest()
            ->get();

        return response()->json([
            'projects' => $projects,
        ], 200);
    }

    // Create a new project
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $project = $request->user()
            ->projects()
            ->create($validated);

        return response()->json([
            'message' => 'Project created successfully.',
            'project' => $project,
        ], 201);
    }

    // Get a specific project
    public function show(Request $request, string $id)
    {
        $project = $request->user()
            ->projects()
            ->withCount('tasks')
            ->findOrFail($id);

        return response()->json([
            'project' => $project,
        ], 200);
    }

    // Update a project
    public function update(Request $request, string $id)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $project = $request->user()
            ->projects()
            ->findOrFail($id);

        $project->update($validated);

        return response()->json([
            'message' => 'Project updated successfully.',
            'project' => $project,
        ], 200);
    }

    // Delete a project
    public function destroy(Request $request, string $id)
    {
        $project = $request->user()
            ->projects()
            ->findOrFail($id);

        if ($project->tasks()->exists()) {
            return response()->json([
                'message' => 'Project cannot be deleted because it has tasks.',
            ], 409);
        }

        $project->delete();

        return response()->json([
            'message' => 'Project deleted successfully.',
        ], 200);
    }
}
