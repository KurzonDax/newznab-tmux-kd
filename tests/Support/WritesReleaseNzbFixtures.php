<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Nzb\NzbService;
use Illuminate\Support\Facades\DB;

/**
 * Inserts a release row and writes its gzipped NZB, one `<file>` per subject.
 */
trait WritesReleaseNzbFixtures
{
    /**
     * @param  list<string>  $subjects  One subject per `<file>` element.
     */
    protected function releaseWithNzbFiles(int $id, array $subjects, int $segmentsPerFile, float $completion): void
    {
        $guid = sprintf('%032x', $id);

        DB::table('releases')->insert([
            'id' => $id,
            'guid' => $guid,
            'nzbstatus' => 1,
            'completion' => $completion,
        ]);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<nzb xmlns="http://www.newzbin.com/DTD/2003/nzb">'."\n";

        foreach ($subjects as $index => $subject) {
            $xml .= '  <file poster="p@example.org" date="1700000000" subject="'.htmlspecialchars($subject, ENT_QUOTES | ENT_XML1).'">'."\n"
                .'    <groups><group>alt.binaries.test</group></groups>'."\n    <segments>\n";

            for ($number = 1; $number <= $segmentsPerFile; $number++) {
                $xml .= '      <segment bytes="900" number="'.$number.'">file'.$index.'part'.$number.'@host</segment>'."\n";
            }

            $xml .= "    </segments>\n  </file>\n";
        }

        $xml .= '</nzb>'."\n";

        file_put_contents(app(NzbService::class)->getNzbPath($guid, 0, true), gzencode($xml));
    }
}
