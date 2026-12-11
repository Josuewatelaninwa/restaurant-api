<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreMenuItemRequest;
use App\Http\Requests\Api\UpdateAvailabilityRequest;
use App\Http\Requests\Api\UpdateMenuItemRequest;
use App\Http\Resources\Api\MenuItemResource;
use App\Models\MenuItem;
use App\Services\ImageResizer;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

#[Group('Plats', 'Plats du menu : recherche, filtres, image et disponibilité.', weight: 4)]
class MenuItemController extends Controller
{
    /**
     * Plus grand côté d'une image de plat enregistrée, en pixels.
     */
    public const IMAGE_MAX_DIMENSION = 800;

    /**
     * Construit le contrôleur avec la réduction d'images commune aux photos et aux plats.
     */
    public function __construct(private ImageResizer $imageResizer) {}

    /**
     * Recherche, filtre, trie et pagine les plats avec leur catégorie chargée.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $menuItems = MenuItem::query()->with('category');
        $search = $request->query('search');

        if (is_string($search) && $search !== '') {
            $menuItems->where(function (Builder $query) use ($search): void {
                $query->where('nom', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%');
            });
        }

        if ($request->filled('category_id')) {
            $menuItems->where('category_id', $request->integer('category_id'));
        }

        $availability = $request->query('disponible');

        if (is_string($availability) && in_array(strtolower($availability), ['0', '1', 'true', 'false'], true)) {
            $menuItems->where('disponible', in_array(strtolower($availability), ['1', 'true'], true));
        }

        $minimumPrice = $request->query('min_prix');

        if (is_numeric($minimumPrice)) {
            $menuItems->where('prix', '>=', $minimumPrice);
        }

        $maximumPrice = $request->query('max_prix');

        if (is_numeric($maximumPrice)) {
            $menuItems->where('prix', '<=', $maximumPrice);
        }

        $requestedSort = $request->query('sort');
        $sort = is_string($requestedSort) && in_array($requestedSort, ['nom', 'prix', 'created_at'], true)
            ? $requestedSort
            : 'nom';
        $requestedDirection = $request->query('direction');
        $direction = is_string($requestedDirection) && in_array(strtolower($requestedDirection), ['asc', 'desc'], true)
            ? strtolower($requestedDirection)
            : 'asc';
        $perPage = min(max($request->integer('per_page', 20), 1), 100);

        return MenuItemResource::collection(
            $menuItems->orderBy($sort, $direction)->paginate($perPage)->withQueryString(),
        );
    }

    /**
     * Crée un plat et stocke son image sur le disque public si elle est fournie.
     */
    public function store(StoreMenuItemRequest $request): JsonResponse
    {
        $attributes = $request->validated();
        $image = $request->file('image');

        if ($image instanceof UploadedFile) {
            $attributes['image'] = $this->storeImage($image);
        }

        $menuItem = MenuItem::query()->create($attributes)->load('category');

        return MenuItemResource::make($menuItem)->response()->setStatusCode(201);
    }

    /**
     * Retourne un plat et sa catégorie.
     */
    public function show(MenuItem $menuItem): MenuItemResource
    {
        return MenuItemResource::make($menuItem->load('category'));
    }

    /**
     * Modifie un plat et remplace son image seulement si une nouvelle image est fournie.
     */
    public function update(UpdateMenuItemRequest $request, MenuItem $menuItem): MenuItemResource
    {
        $attributes = $request->validated();
        $previousImage = $menuItem->image;
        $image = $request->file('image');
        $replacingImage = $image instanceof UploadedFile;

        if ($replacingImage) {
            $attributes['image'] = $this->storeImage($image);
        } else {
            unset($attributes['image']);
        }

        $menuItem->update($attributes);

        if ($replacingImage) {
            $this->deleteImage($previousImage);
        }

        return MenuItemResource::make($menuItem->load('category'));
    }

    /**
     * Modifie uniquement la disponibilité d'un plat.
     */
    public function updateAvailability(
        UpdateAvailabilityRequest $request,
        MenuItem $menuItem,
    ): MenuItemResource {
        $menuItem->update($request->validated());

        return MenuItemResource::make($menuItem->load('category'));
    }

    /**
     * Refuse la suppression d'un plat lié à une commande et supprime son image sinon.
     */
    public function destroy(MenuItem $menuItem): JsonResponse
    {
        if ($menuItem->orderItems()->exists()) {
            return response()->json([
                'message' => 'Ce plat est lié à une commande. Rendez-le indisponible plutôt que de le supprimer.',
            ], 409);
        }

        $image = $menuItem->image;
        $menuItem->delete();
        $this->deleteImage($image);

        return response()->json(['message' => 'Plat supprimé.']);
    }

    /**
     * Retire l'image d'un plat : le fichier est supprimé du disque et `image_url` devient null.
     *
     * Sans effet si le plat n'a pas d'image : la réponse est la même.
     */
    public function destroyImage(MenuItem $menuItem): MenuItemResource
    {
        $image = $menuItem->image;
        $menuItem->update(['image' => null]);
        $this->deleteImage($image);

        return MenuItemResource::make($menuItem->load('category'));
    }

    /**
     * Réduit l'image du plat à 800 px maximum de côté, la réencode et l'enregistre.
     */
    private function storeImage(UploadedFile $image): string
    {
        return $this->imageResizer->storeResized(
            $image,
            'menu',
            self::IMAGE_MAX_DIMENSION,
            'image',
            'L’image est illisible ou endommagée.',
        );
    }

    /**
     * Supprime une image existante et signale explicitement un échec du disque.
     */
    private function deleteImage(?string $path): void
    {
        if ($path !== null && $path !== '' && ! Storage::disk('public')->delete($path)) {
            throw new RuntimeException('Impossible de supprimer l’image du plat.');
        }
    }
}
