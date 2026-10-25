<?php

namespace LowListTests;

class FoundationArtifactTest extends TestCase
{
    /**
     * Execute the distributed archive while verifying source, signature and layout.
     *
     * @return void
     */
    public function testBuiltArchiveMatchesScopedSource(): void
    {
        $build = dirname(__DIR__, 3) . '/BuildScripts/Foundation/';
        $metadata = json_decode(file_get_contents($build . 'provenance.json'), true);
        $archive = new \Phar(PATH_THIRD . 'low_list/low_list.phar');
        $this->assertSame('SHA-1', $archive->getSignature()['hash_type']);
        $this->assertSame('low_list.phar', $archive->getAlias());
        $this->assertNull($archive->getMetadata());
        $this->assertCount(count($metadata['members']) + 1, $archive);
        $this->assertSame(file_get_contents($build . 'stub.php'), $archive->getStub());
        $this->assertSame(strlen($archive->getStub()), \Extract_low_list::LEN);
        foreach (new \RecursiveIteratorIterator($archive) as $path => $file) {
            $member = substr($path, strlen('phar://' . PATH_THIRD . 'low_list/low_list.phar/'));
            $this->assertSame(file_get_contents($build . 'source/' . $member), $file->getContent(), $member);
            $this->assertFalse($file->isCompressed(), $member);
            $this->assertNull($file->getMetadata(), $member);
            $mode = isset($metadata['members'][$member]) ? $metadata['members'][$member]['permissions'] : 0755;
            $this->assertSame(ini_get('phar.readonly') ? $mode & ~0222 : $mode, $file->getPerms() & 0777, $member);
        }
        preg_match("/<<<'JS'\\n(.*?)\\nJS;/s", $archive['FluxCapacitor/Conduit/Version.php']->getContent(), $javascript);
        $this->assertSame($metadata['generated_license_javascript_sha256'], hash('sha256', $javascript[1]));
    }
}
