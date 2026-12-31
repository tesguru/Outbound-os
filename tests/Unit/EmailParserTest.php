<?php

namespace Tests\Unit;

use App\Services\EmailParser;
use PHPUnit\Framework\TestCase;

class EmailParserTest extends TestCase
{
    public function test_extracts_deduplicates_and_normalizes_pasted_emails(): void
    {
        $parser = new EmailParser();
        $result = $parser->parse("John@Acme.com, john@acme.com\ninfo@tech.co; bad-address\n  Sarah <sarah@tech.co> \n");

        $this->assertSame(5, $result['detected']);
        $this->assertSame(4, $result['valid_count']);
        $this->assertSame(1, $result['duplicates_removed']);
        $this->assertSame(1, $result['invalid_formats']);
        $this->assertCount(3, $result['emails']);
        $this->assertSame([
            'email' => 'John@Acme.com',
            'normalized_email' => 'john@acme.com',
            'domain' => 'acme.com',
        ], $result['emails'][0]);
        $this->assertSame('info@tech.co', $result['emails'][1]['normalized_email']);
        $this->assertSame('sarah@tech.co', $result['emails'][2]['normalized_email']);
        $this->assertSame(['bad-address'], $result['invalid']);
    }

    public function test_invalid_syntax_and_domains_are_rejected(): void
    {
        $parser = new EmailParser();
        $result = $parser->parse("plain-text\nuser@localhost\nfoo@bar\nvalid@example.org");

        $this->assertSame(4, $result['detected']);
        $this->assertSame(3, $result['invalid_formats']);
        $this->assertCount(1, $result['emails']);
        $this->assertSame('valid@example.org', $result['emails'][0]['normalized_email']);
    }
}
