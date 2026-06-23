<?php

/**
 * TOBENTO
 *
 * @copyright   Tobias Strub, TOBENTO
 * @license     MIT License, see LICENSE file distributed with this source code.
 * @author      Tobias Strub
 * @link        https://www.tobento.ch
 */

declare(strict_types=1);

namespace Tobento\App\ImportExport\Test\Feature\Modifier;

use Tobento\App\AppInterface;
use Tobento\App\ImportExport\Modifier\LanguageModifier;
use Tobento\App\Testing\TestCase;
use Tobento\Service\Language\LanguagesInterface;
use Tobento\Service\ReadWrite\Reader\IterableReader;
use Tobento\Service\ReadWrite\Writer\NullWriter;
use Tobento\Service\ReadWrite\Row\Row;

class LanguageModifierTest extends TestCase
{
    use \Tobento\App\Testing\Addon\LanguagesAddon;
    
    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');
        
        $app->boot(\Tobento\App\ImportExport\Test\App\Boot\Resources::class);
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
                
        return $app;
    }
    
    private function reader(): IterableReader
    {
        return new IterableReader([]);
    }

    private function writer(): NullWriter
    {
        return new NullWriter();
    }

    public function testSingleModeWithStringReturnsString(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'single',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => 'Title',
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            'Title',
            $modified->all()['title']
        );
    }
    
    public function testSingleModeWithLocalizedArrayReturnsFirstSelectLocale(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'single',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => ['en' => 'Title', 'de' => 'Titel'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            'Title',
            $modified->all()['title']
        );
    }
    
    public function testSingleModeWithLocalizedArrayReturnsFirstSelectLocaleDe(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en', 'de');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'single',
            selectedLanguages: ['de', 'en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => ['en' => 'Title', 'de' => 'Titel'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            'Titel',
            $modified->all()['title']
        );
    }
    
    public function testSingleModeWithLocalizedArrayReturnsOnlyValidLocaleValues(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'single',
            selectedLanguages: ['de', 'en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => ['en' => 'Title', 'de' => 'Titel'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            'Title',
            $modified->all()['title']
        );
    }
    
    public function testSingleModeWithArrayReturnsOrgValueIfNotLocalized(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en', 'de');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'single',
            selectedLanguages: ['de', 'en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => ['foo' => 'Title', 'bar' => 'Titel'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['foo' => 'Title', 'bar' => 'Titel'],
            $modified->all()['title']
        );
    }

    public function testSingleModeWithSubLocalizedArrayReturnsFirstSelectLocale(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'single',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'meta' => [
                'title' => ['en' => 'Title', 'de' => 'Titel'],
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['title' => 'Title'],
            $modified->all()['meta']
        );
    }
    
    public function testSingleModeWithSubLocalizedArrayReturnsFirstSelectLocaleDe(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en', 'de');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'single',
            selectedLanguages: ['de', 'en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'meta' => [
                'title' => ['en' => 'Title', 'de' => 'Titel'],
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['title' => 'Titel'],
            $modified->all()['meta']
        );
    }
    
    public function testSingleModeWithSubLocalizedArrayReturnsOnlyValidLocales(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'single',
            selectedLanguages: ['de', 'en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'meta' => [
                'title' => ['en' => 'Title', 'de' => 'Titel'],
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['title' => 'Title'],
            $modified->all()['meta']
        );
    }
    
    public function testSingleModeWithSubArrayReturnsOrgValueIfNotLocalized(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en', 'de');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'single',
            selectedLanguages: ['de', 'en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'meta' => [
                'title' => ['foo' => 'Title', 'bar' => 'Titel'],
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['title' => ['foo' => 'Title', 'bar' => 'Titel']],
            $modified->all()['meta']
        );
    }
    
    public function testAllInOneModeWithStringReturnsString(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'all-in-one',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => 'Title',
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            'Title',
            $modified->all()['title']
        );
    }
    
    public function testAllInOneModeWithLocalizedArray(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'all-in-one',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => ['en' => 'Title', 'de' => 'Titel'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            json_encode(['en' => 'Title'], JSON_UNESCAPED_UNICODE),
            $modified->all()['title']
        );
    }
    
    public function testAllInOneModeWithLocalizedArrayMultiple(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en', 'de');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'all-in-one',
            selectedLanguages: ['en', 'de'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => ['en' => 'Title', 'de' => 'Titel'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            json_encode(['en' => 'Title', 'de' => 'Titel'], JSON_UNESCAPED_UNICODE),
            $modified->all()['title']
        );
    }
    
    public function testAllInOneModeWithNonLocalizedArrayReturnsOrgValue(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'all-in-one',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => ['foo' => 'Title', 'bar' => 'Titel'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['foo' => 'Title', 'bar' => 'Titel'],
            $modified->all()['title']
        );
    }
    
    public function testAllInOneModeWithSubArrayStringReturnsString(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'all-in-one',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'meta' => ['title' => 'Title']
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['title' => 'Title'],
            $modified->all()['meta']
        );
    }
    
    public function testAllInOneModeWithSubLocalizedArray(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'all-in-one',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'meta' => [
                'title' => ['en' => 'Title', 'de' => 'Titel'],
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['title' => json_encode(['en' => 'Title'], JSON_UNESCAPED_UNICODE)],
            $modified->all()['meta']
        );
    }
    
    public function testAllInOneModeWithSubNonLocalizedArrayReturnOrgValue(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'all-in-one',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'meta' => [
                'title' => ['foo' => 'Title', 'bar' => 'Titel'],
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['title' => ['foo' => 'Title', 'bar' => 'Titel']],
            $modified->all()['meta']
        );
    }
    
    public function testSplitModeWithStringReturnsString(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'split',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => 'Title',
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            'Title',
            $modified->all()['title']
        );
    }
    
    public function testSplitModeWithLocalizedArray(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'split',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => ['en' => 'Title', 'de' => 'Titel'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['title_en' => 'Title'],
            $modified->all()
        );
    }
    
    public function testSplitModeWithLocalizedArrayMultiple(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en', 'de');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'split',
            selectedLanguages: ['en', 'de'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => ['en' => 'Title', 'de' => 'Titel'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['title_en' => 'Title', 'title_de' => 'Titel'],
            $modified->all()
        );
    }
    
    public function testSplitModeWithNonLocalizedArrayReturnsOrgValue(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'split',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => ['foo' => 'Title', 'bar' => 'Titel'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['foo' => 'Title', 'bar' => 'Titel'],
            $modified->all()['title']
        );
    }
    
    public function testSplitModeWithSubArrayStringReturnsString(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'split',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'meta' => ['title' => 'Title']
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['title' => 'Title'],
            $modified->all()['meta']
        );
    }
    
    public function testSplitModeWithSubLocalizedArray(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'split',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'meta' => [
                'title' => ['en' => 'Title', 'de' => 'Titel'],
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['meta' => ['title_en' => 'Title']],
            $modified->all()
        );
    }
    
    public function testSplitModeWithSubNonLocalizedArrayReturnOrgValue(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $this->withLanguages('en');
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'split',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'meta' => [
                'title' => ['foo' => 'Title', 'bar' => 'Titel'],
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['title' => ['foo' => 'Title', 'bar' => 'Titel']],
            $modified->all()['meta']
        );
    }
    
    public function testRawModeWithStringReturnsString(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'raw',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => 'Title',
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            'Title',
            $modified->all()['title']
        );
    }
    
    public function testRawModeWithLocaliedArrayReturnsAll(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'raw',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => ['en' => 'Title', 'de' => 'Titel'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['en' => 'Title', 'de' => 'Titel'],
            $modified->all()['title']
        );
    }
    
    public function testRawModeWithNonLocaliedArrayReturnsAll(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $app = $this->bootingApp();
        
        $modifier = new LanguageModifier(
            mode: 'raw',
            selectedLanguages: ['en'],
            languages: $app->get(LanguagesInterface::class),
        );

        $row = new Row(1, [
            'title' => ['foo' => 'Title', 'bar' => 'Titel'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['foo' => 'Title', 'bar' => 'Titel'],
            $modified->all()['title']
        );
    }    
}