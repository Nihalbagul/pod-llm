<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    public function index()
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return response()->json($categories);
    }

    public function store(Request $request)
    {
        $this->ensureAdmin($request->user());

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:categories,name'],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        $category = DB::transaction(function () use ($validated) {
            return Category::create([
                'name' => $validated['name'],
                'slug' => Str::slug($validated['name']),
                'description' => $validated['description'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ]);
        });

        return response()->json($category, Response::HTTP_CREATED);
    }

    public function show(Category $category)
    {
        return response()->json($category);
    }

    public function update(Request $request, Category $category)
    {
        $this->ensureAdmin($request->user());

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255', 'unique:categories,name,' . $category->id],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        DB::transaction(function () use ($category, $validated) {
            $category->fill($validated);

            if (array_key_exists('name', $validated)) {
                $category->slug = Str::slug($validated['name']);
            }

            $category->save();
        });

        return response()->json($category->fresh());
    }

    public function destroy(Request $request, Category $category)
    {
        $this->ensureAdmin($request->user());

        $category->delete();

        return response()->json([
            'message' => 'Category deleted.',
        ]);
    }

    protected function ensureAdmin(?User $user): void
    {
        abort_unless($user && $user->isAdmin(), Response::HTTP_FORBIDDEN, 'Admin privileges required.');
    }
}
