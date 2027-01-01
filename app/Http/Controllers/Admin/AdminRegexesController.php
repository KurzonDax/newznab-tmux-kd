<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BasePageController;
use App\Models\Category;
use App\Services\RegexService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The list and the add/edit form the category, collection and release naming regex screens
 * share. Each screen names its table, titles and views, its form defaults, its Add-form value,
 * whether an empty description is stored as '', and any view data of its own.
 */
abstract class AdminRegexesController extends BasePageController
{
    /** The regex table, which also names the list route (`admin/<table>-list`). */
    abstract protected function table(): string;

    /** The screen's title stem: "Category Regex", "Collections Regex", "Release Naming Regex". */
    abstract protected function titleStem(): string;

    /** The views' stem under admin.regexes: `<stem>-list` and `<stem>-edit`. */
    abstract protected function viewStem(): string;

    /** @return array<string, mixed> the form's values before a regex is loaded */
    abstract protected function defaultRegex(): array;

    /**
     * The Add form's values (no id in the request).
     *
     * @param  array<string, mixed>  $defaults  defaultRegex()
     * @return array<string, mixed>
     */
    protected function addFormRegex(array $defaults): array
    {
        return $defaults;
    }

    /** Whether an empty description is stored as '' on submit. */
    protected function storesEmptyDescription(): bool
    {
        return true;
    }

    /** @return array<string, mixed> view data the edit form of this screen adds */
    protected function editViewData(): array
    {
        return [];
    }

    /**
     * @throws \Exception
     */
    public function index(Request $request): mixed
    {
        $regexes = new RegexService($this->table());

        $meta_title = $title = $this->titleStem().' List';

        $group = $this->scalarInput($request, 'group');
        $regex = $regexes->getRegex($group);

        $this->viewData = array_merge($this->viewData, [
            'group' => $group,
            'regex' => $regex,
            'title' => $title,
            'meta_title' => $meta_title,
        ]);

        return view('admin.regexes.'.$this->viewStem().'-list', $this->viewData);
    }

    /**
     * @return RedirectResponse|View
     *
     * @throws \Exception
     */
    public function edit(Request $request)
    {
        $regexes = new RegexService($this->table());
        $error = '';
        $regex = $this->defaultRegex();
        $meta_title = $title = $this->titleStem();

        switch ($request->input('action') ?? 'view') {
            case 'submit':
                if (empty($request->input('group_regex'))) {
                    $error = 'Group regex must not be empty!';
                    break;
                }

                if (empty($request->input('regex'))) {
                    $error = 'Regex cannot be empty';
                    break;
                }

                if ($this->storesEmptyDescription() && empty($request->input('description'))) {
                    $request->merge(['description' => '']);
                }

                if (! is_numeric($request->input('ordinal')) || $request->input('ordinal') < 0) {
                    $error = 'Ordinal must be a number, 0 or higher.';
                    break;
                }

                if (empty($request->input('id'))) {
                    $regexes->addRegex($request->all());
                } else {
                    $regexes->updateRegex($request->all());
                }

                return redirect()->to('admin/'.$this->table().'-list');

            case 'view':
            default:
                if ($request->has('id')) {
                    $meta_title = $title = $this->titleStem().' Edit';
                    $id = filter_var($request->input('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($id === false) {
                        abort(404);
                    }

                    $regex = $regexes->getRegexByID($id);
                } else {
                    $meta_title = $title = $this->titleStem().' Add';
                    $regex = $this->addFormRegex($regex);
                }
                break;
        }

        $this->viewData = array_merge($this->viewData, [
            'error' => $error,
            'regex' => (object) $regex,
            'status_ids' => [Category::STATUS_ACTIVE, Category::STATUS_INACTIVE],
            'status_names' => ['Yes', 'No'],
        ], $this->editViewData(), [
            'title' => $title,
            'meta_title' => $meta_title,
        ]);

        return view('admin.regexes.'.$this->viewStem().'-edit', $this->viewData);
    }
}
