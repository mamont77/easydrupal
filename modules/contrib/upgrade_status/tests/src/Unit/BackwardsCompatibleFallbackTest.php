<?php

namespace Drupal\Tests\upgrade_status\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\upgrade_status\BackwardsCompatibleFallback;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

// cspell:ignore deprecationhelper BACKWARDSCOMPATIBLECALL
/**
 * Tests finding the deprecated callables of backwardsCompatibleCall().
 *
 * @group upgrade_status
 */
#[Group('upgrade_status')]
final class BackwardsCompatibleFallbackTest extends UnitTestCase {

  /**
   * Tests which code is in the deprecated callable.
   *
   * @param string $code
   *   The PHP code, without the opening tag.
   * @param string[] $expected
   *   The code of each deprecated callable, without whitespace.
   *
   * @dataProvider providerRanges
   */
  #[DataProvider('providerRanges')]
  public function testRanges(string $code, array $expected): void {
    $tokens = array_values(array_filter(
      \PhpToken::tokenize('<?php ' . $code),
      static fn (\PhpToken $token): bool => !$token->isIgnorable(),
    ));
    $this->assertSame($expected, $this->getCode($tokens, BackwardsCompatibleFallback::findRanges($tokens)));

    // The same tokens with whitespace and in the format of token_get_all().
    $raw = token_get_all('<?php ' . $code);
    $this->assertSame($expected, $this->getCode($raw, BackwardsCompatibleFallback::findRanges($raw)));
  }

  /**
   * Provides code and the code of its deprecated callables.
   */
  public static function providerRanges(): \Generator {
    $call = 'DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, "11.2.0", %s, %s)';
    yield 'arrow functions' => [
      sprintf($call, 'fn() => new(1)', 'fn() => old(2)') . ';',
      ['fn()=>old(2)'],
    ];
    yield 'multiple lines' => [
      "DeprecationHelper::backwardsCompatibleCall(\n  \\Drupal::VERSION,\n  '11.2.0',\n  fn() => \$q\n    ->fetchAll(FetchAs::Associative),\n  fn() => \$q\n    ->execute()\n    ->fetchAll(\\PDO::FETCH_ASSOC),\n);",
      ['fn()=>$q->execute()->fetchAll(\PDO::FETCH_ASSOC)'],
    ];
    yield 'closures' => [
      sprintf($call, 'function () { return [1, 2]; }', 'function () use ($a, $b): array { return [$a, $b]; }') . ';',
      ['function()use($a,$b):array{return[$a,$b];}'],
    ];
    yield 'commas in nested code' => [
      sprintf($call, 'fn() => [1, 2]', 'fn() => [f(1, 2), ["a" => g(3, 4)], match ($x) { 1, 2 => h(5, 6), default => 7 }, "a,b", "{$a[1]}"]') . ';',
      ['fn()=>[f(1,2),["a"=>g(3,4)],match($x){1,2=>h(5,6),default=>7},"a,b","{$a[1]}"]'],
    ];
    yield 'brackets and commas in strings with variables' => [
      sprintf($call, 'fn() => new_code("$a ($b)", "$c,$d", "[$e")', 'fn() => old("$a ($b)", "$c,$d", "($e)", 1)') . ';',
      ['fn()=>old("$a ($b)","$c,$d","($e)",1)'],
    ];
    yield 'brackets in a heredoc' => [
      sprintf($call, 'fn() => 1', "fn() => old(<<<EOT\n\$a)\$b,(\nEOT, 2)") . ';',
      ["fn()=>old(<<<EOT\n\$a)\$b,(\nEOT,2)"],
    ];
    yield 'attribute in the callable' => [
      sprintf($call, 'fn() => 1', '#[Pure] fn() => 2') . ';',
      ['#[Pure]fn()=>2'],
    ];
    yield 'trailing comma' => [
      'DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2,);',
      ['fn()=>2'],
    ];
    yield 'result is used' => [
      '$x = 1 + DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2)->a() + 3;',
      ['fn()=>2'],
    ];
    yield 'nested in the current callable' => [
      sprintf($call, sprintf($call, 'fn() => 1', 'fn() => inner_old()'), 'fn() => outer_old()') . ';',
      ['fn()=>outer_old()', 'fn()=>inner_old()'],
    ];
    yield 'nested in the deprecated callable' => [
      sprintf($call, 'fn() => 1', sprintf($call, 'fn() => inner_new()', 'fn() => inner_old()')) . ';',
      [
        'DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION,"11.2.0",fn()=>inner_new(),fn()=>inner_old())',
        'fn()=>inner_old()',
      ],
    ];
    yield 'named arguments' => [
      'DeprecationHelper::backwardsCompatibleCall(deprecatedCallable: fn() => old(1, 2), currentCallable: fn() => new(), currentVersion: $v, deprecatedVersion: "1");',
      ['fn()=>old(1,2)'],
    ];
    yield 'named after positional' => [
      'DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, deprecatedCallable: fn() => 2);',
      ['fn()=>2'],
    ];
    yield 'alias' => [
      'use Drupal\Component\Utility\DeprecationHelper as Helper; Helper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);',
      ['fn()=>2'],
    ];
    yield 'import' => [
      'use Drupal\Component\Utility\DeprecationHelper; DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);',
      ['fn()=>2'],
    ];
    yield 'group import' => [
      'use Drupal\Component\Utility\{Html, DeprecationHelper as Helper}; Helper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);',
      ['fn()=>2'],
    ];
    yield 'full name' => [
      '\Drupal\Component\Utility\DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);',
      ['fn()=>2'],
    ];
    yield 'imported namespace' => [
      'use Drupal\Component\Utility; Utility\DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);',
      ['fn()=>2'],
    ];
    yield 'case of the names' => [
      'deprecationhelper::BACKWARDSCOMPATIBLECALL($v, "1", fn() => 1, fn() => 2);',
      ['fn()=>2'],
    ];
    yield 'closure use is not an import' => [
      '$f = function () use ($helper) {}; DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);',
      ['fn()=>2'],
    ];

    // Calls that are not on the deprecation helper.
    yield 'instance method' => [
      '$this->backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);',
      [],
    ];
    yield 'self method' => ['self::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);', []];
    yield 'other class' => ['Other::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);', []];
    yield 'other full name' => [
      '\Other\DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);',
      [],
    ];
    yield 'other class imported as the name' => [
      'use Other\DeprecationHelper; DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);',
      [],
    ];
    yield 'other class with an alias' => [
      'use Other\Helper as DeprecationHelper; DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);',
      [],
    ];
    yield 'alias of another class' => [
      'use Drupal\Core\Html as Helper; Helper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);',
      [],
    ];
    yield 'function' => ['backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);', []];
    yield 'other method' => ['DeprecationHelper::otherMethod($v, "1", fn() => 1, fn() => 2);', []];
    yield 'not a call' => ['DeprecationHelper::backwardsCompatibleCall;', []];

    // Calls that can't be understood skip nothing.
    yield 'too few arguments' => [
      'DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1);',
      [],
    ];
    yield 'no arguments' => ['DeprecationHelper::backwardsCompatibleCall();', []];
    yield 'too many arguments' => [
      'DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2, fn() => 3);',
      [],
    ];
    yield 'empty argument' => [
      'DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, , fn() => 2);',
      [],
    ];
    yield 'unknown name' => [
      'DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, other: fn() => 2);',
      [],
    ];
    yield 'name without a value' => [
      'DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, deprecatedCallable: );',
      [],
    ];
    yield 'same parameter twice' => [
      'DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2, deprecatedCallable: fn() => 3);',
      [],
    ];
    yield 'positional after named' => [
      'DeprecationHelper::backwardsCompatibleCall(currentVersion: $v, "1", fn() => 1, fn() => 2);',
      [],
    ];
    yield 'unpacked arguments' => [
      'DeprecationHelper::backwardsCompatibleCall(...$arguments);',
      [],
    ];
    yield 'named, without the deprecated callable' => [
      'DeprecationHelper::backwardsCompatibleCall(currentVersion: $v, deprecatedVersion: "1", currentCallable: fn() => 1);',
      [],
    ];
    yield 'not closed' => [
      'DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2',
      [],
    ];
    yield 'wrong bracket' => [
      'DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => 1, fn() => [2)]);',
      [],
    ];
    yield 'no tokens' => ['', []];
  }

  /**
   * Tests removing the deprecated callables from tokens.
   */
  public function testRemoveFallbacks(): void {
    $code = '<?php $a = DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => new_code($_SESSION["a"]), fn() => $_SESSION["b"]); $c = $_SESSION["c"];';
    $texts = static fn (array $tokens): string => implode('', array_map(static fn ($token) => is_array($token) ? $token[1] : (is_string($token) ? $token : $token->text), $tokens));
    $expected = '<?php $a = DeprecationHelper::backwardsCompatibleCall($v, "1", fn() => new_code($_SESSION["a"]), ); $c = $_SESSION["c"];';
    $this->assertSame($expected, $texts(BackwardsCompatibleFallback::removeFallbacks(\PhpToken::tokenize($code))));
    $this->assertSame($expected, $texts(BackwardsCompatibleFallback::removeFallbacks(token_get_all($code))));

    // Code without a deprecated callable is not changed.
    $code = '<?php $this->backwardsCompatibleCall($v, "1", fn() => 1, fn() => 2);';
    $this->assertSame($code, $texts(BackwardsCompatibleFallback::removeFallbacks(\PhpToken::tokenize($code))));

    // Code without the name of the method is not changed, and the tokens are
    // a list again after a filter.
    $code = '<?php $a = $_SESSION["a"];';
    $filtered = array_filter(\PhpToken::tokenize($code), static fn (\PhpToken $token): bool => !$token->isIgnorable());
    $this->assertFalse(array_is_list($filtered));
    $result = BackwardsCompatibleFallback::removeFallbacks($filtered);
    $this->assertTrue(array_is_list($result));
    $this->assertSame('$a=$_SESSION["a"];', $texts($result));
    $this->assertSame([], BackwardsCompatibleFallback::findRanges(token_get_all($code)));
  }

  /**
   * Gets the code in ranges of tokens.
   *
   * @param array $tokens
   *   The tokens.
   * @param array<array{int, int}> $ranges
   *   The ranges.
   *
   * @return string[]
   *   The code of each range, without whitespace.
   */
  private function getCode(array $tokens, array $ranges): array {
    $code = [];
    foreach ($ranges as [$first, $last]) {
      $text = '';
      for ($index = $first; $index <= $last; $index++) {
        $token = $tokens[$index];
        $type = is_array($token) ? $token[0] : ($token instanceof \PhpToken ? $token->id : NULL);
        if (!in_array($type, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE)) {
          $text .= is_array($token) ? $token[1] : (is_string($token) ? $token : $token->text);
        }
      }
      $code[] = $text;
    }
    return $code;
  }

}
