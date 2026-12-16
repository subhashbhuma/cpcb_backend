<?php

namespace Tests\Unit;

use App\Http\Resources\PublicAnnouncementResource;
use App\Http\Resources\PublicCpcbResource;
use App\Http\Resources\PublicTenderResource;
use App\Models\Announcement;
use App\Models\LatestCpcb;
use App\Models\Page;
use App\Models\PageFile;
use App\Models\Tender;
use App\Services\PageFileMetaEnricher;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Tests\TestCase;

class PageFileMetaEnricherTest extends TestCase
{
    private string $tempStorage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempStorage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cpcb_meta_test_' . uniqid('', true);
        mkdir($this->tempStorage . DIRECTORY_SEPARATOR . 'medias', 0777, true);
        mkdir($this->tempStorage . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR . 'en', 0777, true);
        mkdir($this->tempStorage . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR . 'hi', 0777, true);

        // Create deterministic sample files
        file_put_contents($this->tempStorage . DIRECTORY_SEPARATOR . 'medias' . DIRECTORY_SEPARATOR . 'sample.pdf', str_repeat('A', 2048));
        file_put_contents($this->tempStorage . DIRECTORY_SEPARATOR . 'medias' . DIRECTORY_SEPARATOR . 'photo.png', str_repeat('B', 1536));
        file_put_contents($this->tempStorage . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR . 'en' . DIRECTORY_SEPARATOR . 'guide.pdf', str_repeat('C', 1024));
        file_put_contents($this->tempStorage . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR . 'hi' . DIRECTORY_SEPARATOR . 'guide_hi.pdf', str_repeat('D', 3072));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempStorage);
        parent::tearDown();
    }

    public function test_enriches_file_and_image_links_in_html_and_preserves_utf8(): void
    {
        $enricher = new PageFileMetaEnricher($this->tempStorage);

        $html = '<table><tbody><tr>'
            . '<td><img src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7">'
            . '<a href="https://164.52.202.77/cpcb/storage/medias/sample.pdf">Technical Guideline</a></td>'
            . '<td><a href="/storage/medias/photo.png">Site Map</a></td>'
            . '<td><a href="/activities/technical-guidelines">Internal Page</a></td>'
            . '<td><a href="https://example.org/docs/external.docx">External Doc</a></td>'
            . '<td><a href="https://164.52.202.77/cpcb/storage/medias/sample.pdf">दिशानिर्देश</a></td>'
            . '</tr></tbody></table>';

        $enriched = $enricher->enrichHtml($html);

        $this->assertStringContainsString(
            'Technical Guideline <span class="file-meta-badge" style="color: #8b0000; font-weight: 500;">(Type: PDF, Size: 2.00 KB)</span>',
            $enriched
        );
        $this->assertStringContainsString(
            'Site Map <span class="file-meta-badge" style="color: #8b0000; font-weight: 500;">(Type: PNG, Size: 1.50 KB)</span>',
            $enriched
        );
        $this->assertStringContainsString('>Internal Page</a>', $enriched);
        $this->assertStringContainsString(
            'External Doc <span class="file-meta-badge" style="color: #8b0000; font-weight: 500;">(Type: DOCX)</span>',
            $enriched
        );
        $this->assertStringContainsString(
            'दिशानिर्देश <span class="file-meta-badge" style="color: #8b0000; font-weight: 500;">(Type: PDF, Size: 2.00 KB)</span>',
            $enriched
        );
        $this->assertStringContainsString('data:image/gif;base64,', $enriched);
    }

    public function test_enriches_public_files_code_links_and_avoids_double_badges(): void
    {
        $enricher = new PageFileMetaEnricher($this->tempStorage);
        $code = base64_encode('storage/medias/sample.pdf');

        $html = '<p><a href="http://localhost:8000/api/public-files?code=' . urlencode($code) . '">SOP Document</a></p>'
            . '<p><a href="/storage/medias/sample.pdf">Already Tagged (Type: PDF, Size: 2.00 KB)</a></p>';

        $enriched = $enricher->enrichHtml($html);

        $this->assertStringContainsString(
            'SOP Document <span class="file-meta-badge" style="color: #8b0000; font-weight: 500;">(Type: PDF, Size: 2.00 KB)</span>',
            $enriched
        );
        $this->assertSame(1, substr_count($enriched, 'Already Tagged (Type: PDF, Size: 2.00 KB)'));
    }

    public function test_enriches_image_title_attribute_for_non_data_image_urls(): void
    {
        $enricher = new PageFileMetaEnricher($this->tempStorage);

        $html = '<p><img src="/storage/medias/photo.png" alt="Diagram"></p>';
        $enriched = $enricher->enrichHtml($html);

        $this->assertStringContainsString('title="Diagram (Type: PNG, Size: 1.50 KB)"', $enriched);
    }

    public function test_prevents_path_traversal_outside_storage_root(): void
    {
        $enricher = new PageFileMetaEnricher($this->tempStorage);

        $badge = $enricher->formatBadgeForUrl('/storage/../../etc/passwd.pdf');

        // Falls back to type only since path traversal cannot resolve a local file
        $this->assertSame('(Type: PDF)', $badge);
    }

    public function test_enriches_page_model_content_and_page_files_in_memory(): void
    {
        $enricher = new PageFileMetaEnricher($this->tempStorage);

        $page = new Page([
            'title' => 'Test Page',
            'content' => '<p><a href="/storage/medias/sample.pdf">Guideline</a></p>',
            'content_hi' => '<p><a href="/storage/medias/sample.pdf">मानक संचालन प्रक्रिया</a></p>',
        ]);

        $file = new PageFile([
            'title' => 'Attached Guide',
            'title_hi' => 'संलग्न गाइड',
            'file_name' => 'guide.pdf',
            'file_name_hi' => 'guide_hi.pdf',
        ]);

        $page->setRelation('files', new EloquentCollection([$file]));

        $result = $enricher->enrichPage($page);

        $this->assertStringContainsString(
            'Guideline <span class="file-meta-badge" style="color: #8b0000; font-weight: 500;">(Type: PDF, Size: 2.00 KB)</span>',
            $result->content
        );
        $this->assertStringContainsString(
            'मानक संचालन प्रक्रिया <span class="file-meta-badge" style="color: #8b0000; font-weight: 500;">(Type: PDF, Size: 2.00 KB)</span>',
            $result->content_hi
        );
        $this->assertSame('Attached Guide (Type: PDF, Size: 1.00 KB)', $result->files[0]->title);
        $this->assertSame('संलग्न गाइड (Type: PDF, Size: 3.00 KB)', $result->files[0]->title_hi);
    }

    public function test_enriches_title_from_base64_encoded_storage_identifier(): void
    {
        $enricher = new PageFileMetaEnricher($this->tempStorage);

        $encodedPdf = base64_encode('medias/sample.pdf');
        // '?' at byte index 47 (3k+2) produces '/' in standard base64 output
        $encodedWithSlash = base64_encode('https://example.com/storage/medias/sample12.pdf?v=1');
        $this->assertStringContainsString('/', $encodedWithSlash);
        $encodedMissing = base64_encode('tenders/en/external_or_missing.pdf');

        $this->assertSame(
            'Tender Notice (Type: PDF, Size: 2.00 KB)',
            $enricher->enrichTitle('Tender Notice', $encodedPdf)
        );
        $this->assertSame(
            'Slash Base64 (Type: PDF)',
            $enricher->enrichTitle('Slash Base64', $encodedWithSlash)
        );
        $this->assertSame(
            'Missing Tender (Type: PDF)',
            $enricher->enrichTitle('Missing Tender', $encodedMissing)
        );
        $this->assertSame(
            'Already Tagged (Type: PDF, Size: 2.00 KB)',
            $enricher->enrichTitle('Already Tagged (Type: PDF, Size: 2.00 KB)', $encodedPdf)
        );
        $this->assertNull($enricher->enrichTitle(null, $encodedPdf));
        $this->assertSame('No File Title', $enricher->enrichTitle('No File Title', null));
    }

    public function test_public_resources_append_type_and_size_to_titles(): void
    {
        $this->app->instance(PageFileMetaEnricher::class, new PageFileMetaEnricher($this->tempStorage));

        $request = Request::create('/');

        $tender = new Tender([
            'title' => 'Supply of Monitors',
            'title_hi' => 'मॉनिटर की आपूर्ति',
            'file_name' => 'missing_tender.pdf',
        ]);
        $tenderArr = (new PublicTenderResource($tender))->toArray($request);
        $this->assertSame('Supply of Monitors (Type: PDF)', $tenderArr['title']);
        $this->assertSame('मॉनिटर की आपूर्ति (Type: PDF)', $tenderArr['title_hi']);

        $latestCpcb = new LatestCpcb([
            'title' => 'Air Quality Update',
            'title_hi' => 'वायु गुणवत्ता अपडेट',
            'file_name' => 'update.pdf',
        ]);
        $cpcbArr = (new PublicCpcbResource($latestCpcb))->toArray($request);
        $this->assertSame('Air Quality Update (Type: PDF)', $cpcbArr['title']);
        $this->assertSame('वायु गुणवत्ता अपडेट (Type: PDF)', $cpcbArr['title_hi']);

        $linkAnnouncement = new Announcement([
            'title' => 'External Portal Notice',
            'title_hi' => 'बाहरी पोर्टल सूचना',
            'file_or_link' => 'link',
            'page_link' => 'https://example.org',
        ]);
        $linkArr = (new PublicAnnouncementResource($linkAnnouncement))->toArray($request);
        $this->assertSame('External Portal Notice', $linkArr['title']);
        $this->assertSame('बाहरी पोर्टल सूचना', $linkArr['title_hi']);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
