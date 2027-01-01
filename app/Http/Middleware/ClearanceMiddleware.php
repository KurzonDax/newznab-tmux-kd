<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\BrowseRoot;
use App\Models\Category;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ClearanceMiddleware
{
    /** The first path segments of the category pages the view permissions guard. */
    private const array CATEGORY_PATHS = ['movies', 'console', 'books', 'audio', 'adult', 'pc', 'tv'];

    /**
     * Handle an incoming request.
     *
     *
     * @throws \Exception
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Admin/Moderator bypass only applies to Admin section pages
        // They should still respect their personal category permission settings
        if ($request->is(['Admin', 'Admin/*'])) {
            if (! $user->hasAnyRole(['Admin', 'Moderator'])) {
                abort(403, 'Unauthorized access to admin area');
            }

            return $next($request);
        }

        // Get the path for pattern matching
        $path = $request->path();

        // Check for browse routes with subcategory - e.g., browse/Movies/HD
        if (preg_match('#^browse/([^/]+)/([^/]+)$#i', $path, $matches)) {
            $parentCategoryName = $matches[1];
            $subcategoryName = $matches[2];

            // First check if the main category is blocked
            $blockedCategory = $this->checkMainCategoryPermission($user, $parentCategoryName);
            if ($blockedCategory) {
                return $this->abortCategoryDisabled($blockedCategory);
            }

            // Then check if the subcategory is excluded (unless it's "All")
            if (strtolower($subcategoryName) !== 'all') {
                $blockedSubcategory = $this->checkSubcategoryExclusion($user, $parentCategoryName, $subcategoryName);
                if ($blockedSubcategory) {
                    return $this->abortCategoryDisabled($blockedSubcategory);
                }
            }

            return $next($request);
        }

        // Check for browse routes without subcategory - e.g., browse/Movies
        if (preg_match('#^browse/([^/]+)$#i', $path, $matches)) {
            $parentCategoryName = $matches[1];

            $blockedCategory = $this->checkMainCategoryPermission($user, $parentCategoryName);
            if ($blockedCategory) {
                return $this->abortCategoryDisabled($blockedCategory);
            }

            return $next($request);
        }

        // The category pages outside those browse forms (movies/…, tv/…, adult/…, browse/tv/a/b, …):
        // each takes its root's view permission.
        $segments = explode('/', strtolower($path));
        $category = $segments[0] === 'browse' ? ($segments[1] ?? '') : $segments[0];
        if (in_array($category, self::CATEGORY_PATHS, true)) {
            $blockedCategory = $this->checkMainCategoryPermission($user, $category);
            if ($blockedCategory) {
                return $this->abortCategoryDisabled($blockedCategory);
            }

            return $next($request);
        }

        return $next($request);
    }

    /**
     * Check if the user has permission to view a main category.
     *
     * The route segment resolves through {@see BrowseRoot::fromRoute()}, so an
     * alias (music, adult, pc) gets exactly the check its canonical name gets.
     *
     * @return string|null The blocked category name, or null if allowed
     */
    protected function checkMainCategoryPermission(mixed $user, string $parentCategoryName): ?string
    {
        $root = BrowseRoot::fromRoute($parentCategoryName);
        $permission = $root?->permission();
        if ($root === null || $permission === null) {
            return null;
        }

        return $user->hasDirectPermission($permission) ? null : $root->hiddenName();
    }

    /**
     * Check if the user has excluded a specific subcategory.
     *
     * @return string|null The blocked "Root - Sub-category" name, or null if allowed
     */
    protected function checkSubcategoryExclusion(mixed $user, string $parentCategoryName, string $subcategoryName): ?string
    {
        $root = BrowseRoot::fromRoute($parentCategoryName);
        $rootId = $root?->categoryId();
        if ($root === null || $rootId === null) {
            return null;
        }

        // Get the subcategory
        $subcategory = Category::query()
            ->where('root_categories_id', $rootId)
            ->whereRaw('LOWER(title) = ?', [strtolower($subcategoryName)])
            ->first();

        if (! $subcategory) {
            return null;
        }

        // Check if this subcategory is in the user's exclusion list
        $isExcluded = $user->excludedCategories()
            ->where('categories_id', $subcategory->id)
            ->exists();

        if ($isExcluded) {
            return $root->hiddenName().' - '.$subcategory->title;
        }

        return null;
    }

    /**
     * Abort with a category disabled response.
     */
    protected function abortCategoryDisabled(string $category): Response
    {
        return response()->view('errors.category-disabled', [
            'category' => $category,
        ], 403);
    }
}
