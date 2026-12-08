<?php

declare(strict_types=1);

namespace Drupal\upgrade_status;

/**
 * Finds the deprecated callables of backwardsCompatibleCall() calls.
 *
 * Projects that support Drupal versions from before a deprecation wrap the
 * change like this:
 *
 * @code
 * DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2.0', fn() => new(), fn() => old());
 * @endcode
 *
 * The fourth argument only runs on the older versions, so deprecated code in
 * it is correct. The analyzers that read the tokens of PHP files, instead of
 * using PHPStan, use this to skip it. PHPStan already ignores it. The third
 * argument runs on the current version, so it is not skipped.
 *
 * Tokens come as PhpToken objects, or as the arrays and strings of
 * token_get_all(), whichever the analyzer already uses.
 */
final class BackwardsCompatibleFallback {

  /**
   * The full name of the class of the helper.
   */
  private const CLASS_NAME = 'Drupal\Component\Utility\DeprecationHelper';

  /**
   * The name of the method.
   */
  private const METHOD = 'backwardsCompatibleCall';

  /**
   * The names of the parameters, in order.
   */
  private const PARAMETERS = ['currentVersion', 'deprecatedVersion', 'currentCallable', 'deprecatedCallable'];

  /**
   * The position of the deprecated callable.
   */
  private const DEPRECATED_CALLABLE = 3;

  /**
   * Finds the ranges of tokens in deprecated callables.
   *
   * A call that can't be understood, like a call with unbalanced brackets,
   * argument unpacking, unknown named arguments or too few arguments, is
   * skipped as a whole, so no tokens of it are ignored.
   *
   * @param array<\PhpToken|array|string> $tokens
   *   The tokens of a file. Whitespace and comments are skipped when they are
   *   present, and do not need to be removed.
   *
   * @return array<array{int, int}>
   *   The first and last position, inclusive, of each deprecated callable in
   *   the list of tokens. The ranges of nested calls can be inside other
   *   ranges.
   */
  public static function findRanges(array $tokens): array {
    // Most files have no call. Checking that first saves a copy of all the
    // tokens of those files.
    if (!self::hasCall($tokens)) {
      return [];
    }
    $tokens = self::normalize($tokens);
    $count = count($tokens);
    $aliases = NULL;
    $ranges = [];
    for ($index = 0; $index < $count; $index++) {
      if ($tokens[$index][0] !== T_STRING || strcasecmp($tokens[$index][1], self::METHOD) !== 0) {
        continue;
      }
      $colons = self::previous($tokens, $index);
      $class = $colons === NULL ? NULL : self::previous($tokens, $colons);
      $open = self::next($tokens, $index);
      if ($colons === NULL || $class === NULL || $open === NULL || $tokens[$colons][0] !== T_DOUBLE_COLON || !self::isCharacter($tokens[$open], '(')) {
        continue;
      }
      $aliases ??= self::findImports($tokens);
      if (!self::isHelper($tokens[$class], $aliases)) {
        continue;
      }
      $range = self::findDeprecatedCallable($tokens, $open);
      if ($range !== NULL) {
        $ranges[] = $range;
      }
    }
    return $ranges;
  }

  /**
   * Removes the deprecated callables from a list of tokens.
   *
   * This is the way for analyzers to ignore them: it leaves the call and its
   * other arguments, and removes the tokens of the deprecated callable, which
   * are balanced, so the analyzers can keep following brackets.
   *
   * @param array<\PhpToken|array|string> $tokens
   *   The tokens of a file.
   *
   * @return array<\PhpToken|array|string>
   *   The tokens, as a list, without the deprecated callables.
   */
  public static function removeFallbacks(array $tokens): array {
    $tokens = array_values($tokens);
    $ranges = self::findRanges($tokens);
    if ($ranges === []) {
      return $tokens;
    }
    foreach ($ranges as [$first, $last]) {
      for ($index = $first; $index <= $last; $index++) {
        unset($tokens[$index]);
      }
    }
    return array_values($tokens);
  }

  /**
   * Checks whether the name of the method is in a list of tokens.
   *
   * @param array<\PhpToken|array|string> $tokens
   *   The tokens of a file.
   *
   * @return bool
   *   TRUE if a token has the name of the method.
   */
  private static function hasCall(array $tokens): bool {
    foreach ($tokens as $token) {
      $text = $token instanceof \PhpToken ? $token->text : (is_array($token) ? $token[1] : $token);
      if (strcasecmp($text, self::METHOD) === 0) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Finds the deprecated callable in the arguments of a call.
   *
   * @param array<array{int|null, string}> $tokens
   *   The normalized tokens.
   * @param int $open
   *   The index of the opening parenthesis of the call.
   *
   * @return array{int, int}|null
   *   The first and last index of the argument, or NULL if the call does not
   *   have clear arguments.
   */
  private static function findDeprecatedCallable(array $tokens, int $open): ?array {
    $count = count($tokens);
    $closers = [')'];
    // Each argument is the range of its tokens, without the name.
    $arguments = [];
    $first = NULL;
    $last = NULL;
    $name = NULL;
    $after_name = FALSE;
    for ($index = $open + 1; $index < $count; $index++) {
      $token = $tokens[$index];
      if (self::isIgnorable($token)) {
        continue;
      }
      // Only the single characters are brackets and commas. Text in a string
      // with variables, like the ")" of "$a ($b)", is not.
      $text = $token[0] === NULL ? $token[1] : NULL;
      if (count($closers) === 1 && ($text === ',' || $text === ')')) {
        if ($first === NULL) {
          // Only a trailing comma can be followed by nothing. Empty
          // arguments, and names without a value, are not clear.
          if ($text !== ')' || $arguments === [] || $after_name) {
            return NULL;
          }
        }
        else {
          $arguments[] = [$name, $first, $last];
        }
        if ($text === ')') {
          return self::selectArgument($arguments);
        }
        $first = $last = $name = NULL;
        $after_name = FALSE;
        continue;
      }
      if ($first === NULL && !$after_name && $token[0] === T_STRING && ($next = self::next($tokens, $index)) !== NULL && self::isCharacter($tokens[$next], ':')) {
        // A named argument. The name is not part of the callable.
        $name = $token[1];
        $after_name = TRUE;
        $index = $next;
        continue;
      }
      if ($first === NULL && $token[0] === T_ELLIPSIS) {
        // Unpacked arguments have an unknown position.
        return NULL;
      }
      $opens = [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE];
      if (in_array($text, ['(', '[', '{'], TRUE) || in_array($token[0], $opens, TRUE)) {
        $closers[] = $text === '(' ? ')' : ($text === '[' || $token[0] === T_ATTRIBUTE ? ']' : '}');
      }
      elseif (in_array($text, [')', ']', '}'], TRUE)) {
        if (array_pop($closers) !== $text) {
          return NULL;
        }
      }
      $first ??= $index;
      $last = $index;
      $after_name = FALSE;
    }
    // The call is not closed.
    return NULL;
  }

  /**
   * Selects the deprecated callable from the arguments of a call.
   *
   * @param array<array{string|null, int, int}> $arguments
   *   The names, first and last token index of the arguments.
   *
   * @return array{int, int}|null
   *   The first and last index of the deprecated callable, or NULL if it can't
   *   be found without doubt.
   */
  private static function selectArgument(array $arguments): ?array {
    $found = [];
    $named = FALSE;
    foreach ($arguments as $position => [$name, $first, $last]) {
      if ($name === NULL) {
        // Positional arguments can't follow named arguments.
        if ($named) {
          return NULL;
        }
        $parameter = self::PARAMETERS[$position] ?? NULL;
      }
      else {
        $named = TRUE;
        $parameter = in_array($name, self::PARAMETERS, TRUE) ? $name : NULL;
      }
      // Too many arguments, an unknown name, or the same parameter twice.
      if ($parameter === NULL || isset($found[$parameter])) {
        return NULL;
      }
      $found[$parameter] = [$first, $last];
    }
    return $found[self::PARAMETERS[self::DEPRECATED_CALLABLE]] ?? NULL;
  }

  /**
   * Checks whether the class of a static call is the deprecation helper.
   *
   * @param array{int|null, string} $token
   *   The normalized token before the double colon.
   * @param array<string, string> $imports
   *   The full names of the imported classes, by lower case alias.
   *
   * @return bool
   *   TRUE if the call is on DeprecationHelper, with its full name, or the
   *   name or alias of an import of it.
   */
  private static function isHelper(array $token, array $imports): bool {
    if ($token[0] === T_NAME_FULLY_QUALIFIED) {
      return strcasecmp(ltrim($token[1], '\\'), self::CLASS_NAME) === 0;
    }
    if ($token[0] === T_STRING) {
      $alias = strtolower($token[1]);
      if (isset($imports[$alias])) {
        return strcasecmp($imports[$alias], self::CLASS_NAME) === 0;
      }
      // Without an import this is the class itself, or a class in the
      // namespace of the file, which the tokens can't tell apart.
      return strcasecmp($token[1], 'DeprecationHelper') === 0;
    }
    // A qualified name starts with an import or a namespace.
    if ($token[0] === T_NAME_QUALIFIED) {
      [$first, $rest] = explode('\\', $token[1], 2) + [1 => ''];
      $alias = strtolower($first);
      return isset($imports[$alias]) && strcasecmp($imports[$alias] . '\\' . $rest, self::CLASS_NAME) === 0;
    }
    return FALSE;
  }

  /**
   * Finds the classes imported by use statements.
   *
   * @param array<array{int|null, string}> $tokens
   *   The normalized tokens.
   *
   * @return array<string, string>
   *   The full names of the imported classes, without a leading backslash, by
   *   lower case alias. Imports of functions and constants are not included.
   */
  private static function findImports(array $tokens): array {
    $imports = [];
    $count = count($tokens);
    for ($index = 0; $index < $count; $index++) {
      if ($tokens[$index][0] !== T_USE) {
        continue;
      }
      $prefix = '';
      $name = NULL;
      $alias = NULL;
      $after_as = FALSE;
      for ($index++; $index < $count; $index++) {
        $token = $tokens[$index];
        if (self::isIgnorable($token)) {
          continue;
        }
        if (in_array($token[0], [T_FUNCTION, T_CONST], TRUE) || (self::isCharacter($token, '(') && $name === NULL && $prefix === '')) {
          // Imports of functions and constants, and variables of closures.
          break;
        }
        if (in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], TRUE)) {
          if ($after_as) {
            $alias = $token[1];
          }
          else {
            $name = ltrim($token[1], '\\');
          }
        }
        elseif ($token[0] === T_AS) {
          $after_as = TRUE;
        }
        elseif ($token[0] === T_NS_SEPARATOR) {
          // The start of a group, like "use Drupal\Component\Utility\{A, B};".
          $prefix = (string) $name . '\\';
          $name = NULL;
        }
        elseif (self::isCharacter($token, ',', ';', '}')) {
          if ($name !== NULL) {
            $full_name = $prefix . $name;
            $imports[strtolower($alias ?? substr(strrchr('\\' . $full_name, '\\'), 1))] = $full_name;
          }
          $name = $alias = NULL;
          $after_as = FALSE;
          if ($token[1] !== ',') {
            break;
          }
        }
      }
    }
    return $imports;
  }

  /**
   * Finds the index of the previous token that is not whitespace or a comment.
   *
   * @param array<array{int|null, string}> $tokens
   *   The normalized tokens.
   * @param int $index
   *   The index to start from.
   *
   * @return int|null
   *   The index, or NULL if there is none.
   */
  private static function previous(array $tokens, int $index): ?int {
    for ($index--; $index >= 0; $index--) {
      if (!self::isIgnorable($tokens[$index])) {
        return $index;
      }
    }
    return NULL;
  }

  /**
   * Finds the index of the next token that is not whitespace or a comment.
   *
   * @param array<array{int|null, string}> $tokens
   *   The normalized tokens.
   * @param int $index
   *   The index to start from.
   *
   * @return int|null
   *   The index, or NULL if there is none.
   */
  private static function next(array $tokens, int $index): ?int {
    for ($index++, $count = count($tokens); $index < $count; $index++) {
      if (!self::isIgnorable($tokens[$index])) {
        return $index;
      }
    }
    return NULL;
  }

  /**
   * Converts tokens to a list of types and texts.
   *
   * @param array<\PhpToken|array|string> $tokens
   *   The tokens, from PhpToken::tokenize() or token_get_all().
   *
   * @return array<array{int|null, string}>
   *   The type and the text of each token. The type is NULL for the single
   *   characters, like brackets and commas, in both formats.
   */
  private static function normalize(array $tokens): array {
    $normalized = [];
    foreach ($tokens as $token) {
      $normalized[] = match (TRUE) {
        // The type of a single character is its character code.
        $token instanceof \PhpToken => [$token->id < 256 ? NULL : $token->id, $token->text],
        is_array($token) => [$token[0], $token[1]],
        default => [NULL, (string) $token],
      };
    }
    return $normalized;
  }

  /**
   * Checks whether a normalized token is one of the given single characters.
   *
   * Text in a string with variables can be the same as a single character,
   * like the ")" of "$a ($b)". That text has a type.
   *
   * @param array{int|null, string} $token
   *   The token.
   * @param string ...$characters
   *   The characters.
   *
   * @return bool
   *   TRUE if the token is one of the characters.
   */
  private static function isCharacter(array $token, string ...$characters): bool {
    return $token[0] === NULL && in_array($token[1], $characters, TRUE);
  }

  /**
   * Checks whether a normalized token is whitespace or a comment.
   *
   * @param array{int|null, string} $token
   *   The token.
   *
   * @return bool
   *   TRUE if the token has no meaning for the code.
   */
  private static function isIgnorable(array $token): bool {
    return in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG], TRUE);
  }

}
