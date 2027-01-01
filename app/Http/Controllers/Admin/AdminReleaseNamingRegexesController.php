<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\AdminRegexTestRequest;
use App\Services\RegexService;
use Illuminate\Validation\ValidationException;

class AdminReleaseNamingRegexesController extends AdminRegexesController
{
    protected function table(): string
    {
        return 'release_naming_regexes';
    }

    protected function titleStem(): string
    {
        return 'Release Naming Regex';
    }

    protected function viewStem(): string
    {
        return 'release-naming';
    }

    protected function defaultRegex(): array
    {
        return ['id' => '', 'group_regex' => '', 'regex' => '', 'description' => '', 'ordinal' => '', 'status' => 1];
    }

    protected function addFormRegex(array $defaults): array
    {
        return ['status' => 1];
    }

    /**
     * @throws \Exception
     */
    public function testRegex(AdminRegexTestRequest $request): mixed
    {
        $meta_title = $title = 'Release Naming Regex Test';

        $group = (string) $request->input('group', '');
        $regex = (string) $request->input('regex', '');
        $showLimit = $request->integer('showlimit', 250);
        $queryLimit = $request->integer('querylimit', 100000);

        $data = null;
        $summary = null;
        if ($request->isSubmitted()) {
            try {
                $summary = (new RegexService('release_naming_regexes'))->testReleaseNamingRegex($group, $regex, $showLimit, $queryLimit);
            } catch (ValidationException $exception) {
                throw $exception->redirectTo($request->url());
            }
            $data = $summary['rows'];
        }

        $this->viewData = array_merge($this->viewData, [
            'group' => $group,
            'regex' => $regex,
            'showlimit' => $showLimit,
            'querylimit' => $queryLimit,
            'data' => $data,
            'summary' => $summary,
            'title' => $title,
            'meta_title' => $meta_title,
        ]);

        return view('admin.regexes.release-naming-test', $this->viewData);
    }
}
