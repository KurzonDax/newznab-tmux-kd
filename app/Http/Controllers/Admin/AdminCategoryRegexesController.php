<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\Category;

class AdminCategoryRegexesController extends AdminRegexesController
{
    protected function table(): string
    {
        return 'category_regexes';
    }

    protected function titleStem(): string
    {
        return 'Category Regex';
    }

    protected function viewStem(): string
    {
        return 'category';
    }

    protected function defaultRegex(): array
    {
        return [
            'id' => '',
            'group_regex' => '',
            'regex' => '',
            'description' => '',
            'ordinal' => '',
            'categories_id' => '',
            'status' => 1,
        ];
    }

    protected function storesEmptyDescription(): bool
    {
        return false;
    }

    protected function editViewData(): array
    {
        $categories_db = Category::query()
            ->select(['c.id', 'c.title', 'cp.title as parent_title'])
            ->from('categories as c')
            ->join('root_categories as cp', 'c.root_categories_id', '=', 'cp.id')
            ->whereNotNull('c.root_categories_id')
            ->orderBy('c.id')
            ->get();

        $category_ids = [];
        $category_names = [];
        foreach ($categories_db as $category_db) {
            $category_ids[] = $category_db->id;
            /** @phpstan-ignore property.notFound */
            $category_names[] = $category_db->parent_title.' '.$category_db->title.': '.$category_db->id;
        }

        return [
            'category_ids' => $category_ids,
            'category_names' => $category_names,
        ];
    }
}
