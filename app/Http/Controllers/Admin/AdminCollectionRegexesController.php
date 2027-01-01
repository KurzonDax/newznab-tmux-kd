<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\AdminRegexTestRequest;
use App\Services\RegexService;
use Illuminate\Validation\ValidationException;

class AdminCollectionRegexesController extends AdminRegexesController
{
    protected function table(): string
    {
        return 'collection_regexes';
    }

    protected function titleStem(): string
    {
        return 'Collections Regex';
    }

    protected function viewStem(): string
    {
        return 'collection';
    }

    protected function defaultRegex(): array
    {
        return ['id' => '', 'regex' => '', 'description' => '', 'group_regex' => '', 'ordinal' => '', 'status' => 1];
    }

    protected function addFormRegex(array $defaults): array
    {
        return $defaults + ['status' => 1];
    }

    /**
     * @throws \Exception
     */
    public function testRegex(AdminRegexTestRequest $request): mixed
    {
        $meta_title = $title = 'Collections Regex Test';

        $group = (string) $request->input('group', '');
        $regex = (string) $request->input('regex', '');
        $limit = $request->integer('limit', 50);

        $data = null;
        $summary = null;
        if ($request->isSubmitted()) {
            try {
                $summary = (new RegexService('collection_regexes'))->testCollectionRegex($group, $regex, $limit);
            } catch (ValidationException $exception) {
                throw $exception->redirectTo($request->url());
            }
            $data = $summary['rows'];
        }

        $this->viewData = array_merge($this->viewData, [
            'group' => $group,
            'regex' => $regex,
            'limit' => $limit,
            'data' => $data,
            'summary' => $summary,
            'title' => $title,
            'meta_title' => $meta_title,
        ]);

        return view('admin.regexes.collection-test', $this->viewData);
    }
}
