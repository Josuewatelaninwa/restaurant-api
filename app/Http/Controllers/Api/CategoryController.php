<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreCategoryRequest;
use App\Http\Requests\Api\UpdateCategoryRequest;
use App\Http\Resources\Api\CategoryResource;
use App\Models\Category;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

#[Group('Catégories', 'Catégories du menu : consultation pour tous, gestion par l’administrateur.', weight: 3)]
class CategoryController extends Controller
{
    /**
     * Retourne les catégories triées par nom, avec leur nombre de plats.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $categories = Category::query()->withCount('menuItems');
        $search = $request->query('search');

        if (is_string($search) && $search !== '') {
            $categories->where('nom', 'like', '%'.$search.'%');
        }

        return CategoryResource::collection($categories->orderBy('nom')->get());
    }

    /**
     * Crée une catégorie et retourne la ressource créée.
     */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = Category::query()->create($request->validated());
        $category->loadCount('menuItems');

        return CategoryResource::make($category)->response()->setStatusCode(201);
    }

    /**
     * Retourne une catégorie avec le nombre de plats associés.
     */
    public function show(Category $category): CategoryResource
    {
        $category->loadCount('menuItems');

        return CategoryResource::make($category);
    }

    /**
     * Modifie le nom d'une catégorie.
     */
    public function update(UpdateCategoryRequest $request, Category $category): CategoryResource
    {
        $category->update($request->validated());
        $category->loadCount('menuItems');

        return CategoryResource::make($category);
    }

    /**
     * Refuse la suppression d'une catégorie qui contient encore des plats.
     */
    public function destroy(Category $category): JsonResponse
    {
        if ($category->menuItems()->exists()) {
            return response()->json([
                'message' => 'Impossible de supprimer une catégorie qui contient des plats.',
            ], 409);
        }

        $category->delete();

        return response()->json(['message' => 'Catégorie supprimée.']);
    }
}
