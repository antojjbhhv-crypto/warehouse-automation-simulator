<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use stdClass;
use WarehouseDashboard\Support\Html;

final class HtmlTest extends TestCase
{
    public function testEscapesQuotesTagsAndAmpersands(): void
    {
        $result = Html::escape('<script>"x" & \'y\'</script>');

        self::assertSame(
            '&lt;script&gt;&quot;x&quot; &amp; &#039;y&#039;&lt;/script&gt;',
            $result,
        );
    }

    public function testHandlesNullScalarsArraysAndObjects(): void
    {
        self::assertSame('', Html::escape(null));
        self::assertSame('0', Html::escape(0));
        self::assertSame('1', Html::escape(true));
        self::assertSame('[]', Html::escape([]));
        self::assertSame(
            '{&quot;tag&quot;:&quot;&lt;b&gt;&quot;}',
            Html::escape(['tag' => '<b>']),
        );

        $object = new stdClass();
        $object->tag = '<b>';
        self::assertSame(
            '{&quot;tag&quot;:&quot;&lt;b&gt;&quot;}',
            Html::escape($object),
        );
    }

    public function testSubstitutesInvalidUtf8(): void
    {
        $result = Html::escape("\xB1\x31");

        self::assertSame('efbfbd31', bin2hex($result));
    }

    public function testRecursiveArrayIsHandledWithoutThrowable(): void
    {
        $value = [];
        $value['self'] = &$value;

        self::assertSame('', Html::escape($value));
    }
}