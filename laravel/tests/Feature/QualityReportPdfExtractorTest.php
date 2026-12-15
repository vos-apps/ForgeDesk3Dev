<?php

namespace Tests\Feature;

use App\Services\QualityReportPdfExtractor;
use Tests\TestCase;

/**
 * Regression coverage for the footer-vs-page-break bug: this sample's
 * "Short Description of Issue" answer is immediately followed on the same
 * page by the form's persistent footer ("Page 1 of 2 ... Powered by ...
 * Downloaded on ..."), which getText() glues onto one line with inconsistent
 * separators, and then a later "Picture of issue*" field. Without the
 * bottom-margin exclusion and the next-label stop condition, both leak into
 * issue_description.
 */
class QualityReportPdfExtractorTest extends TestCase
{
    public function test_footer_and_trailing_field_are_excluded_from_description(): void
    {
        $extractor = new QualityReportPdfExtractor;
        $result = $extractor->extract(__DIR__.'/../Fixtures/quality-report-sample.pdf');

        $this->assertSame("Labeled cut size 119½ actually 119⅞", $result['issue_description']);
        $this->assertStringNotContainsString('Downloaded on', $result['issue_description']);
        $this->assertStringNotContainsString('Page 1 of 2', $result['issue_description']);
        $this->assertStringNotContainsString('Picture of issue', $result['issue_description']);
    }

    public function test_other_plain_fields_still_extract_correctly(): void
    {
        $extractor = new QualityReportPdfExtractor;
        $result = $extractor->extract(__DIR__.'/../Fixtures/quality-report-sample.pdf');

        $this->assertSame('Timothy Chaffee', $result['inspector_name']);
        $this->assertSame('2026-09-02', $result['report_date']);
        $this->assertSame('Howell south west', $result['job_text']);
        $this->assertSame('24A e12', $result['elevation_tag_guess']);
        $this->assertFalse($result['replacement_needed']);
        $this->assertSame('Length/Size Issue', $result['problem_type']);
    }

    /** Page 2 has the photos: smalot warns while reading it, which used to throw the page's text (the description) away. */
    public function test_a_description_on_a_page_with_photos_is_read(): void
    {
        $result = (new QualityReportPdfExtractor)->extract(__DIR__.'/../Fixtures/quality-report-description-on-photo-page.pdf');

        $this->assertSame('Missing shear clip. One hole was drilled', $result['issue_description']);
        $this->assertSame('Kent company', $result['job_text']);
        $this->assertSame('Door transom 3-e2', $result['elevation_tag_guess']);
        $this->assertSame('Missing Hardware', $result['problem_type']);
        $this->assertTrue($result['replacement_needed']);
    }

    /** Newer forms print each answer on its label's line ("Job*Howell sw"). */
    public function test_answers_on_the_label_line_are_read(): void
    {
        $result = (new QualityReportPdfExtractor)->extract(__DIR__.'/../Fixtures/quality-report-inline-answers.pdf');

        $this->assertSame('2026-10-28', $result['report_date']);
        $this->assertSame('Howell sw', $result['job_text']);
        $this->assertSame('36 e18', $result['elevation_tag_guess']);
        $this->assertSame('Missing the 4" cap for this frame', $result['issue_description']);
        $this->assertSame('Nathan Kuyt', $result['inspector_name']);
        $this->assertTrue($result['replacement_needed']);
    }
}
