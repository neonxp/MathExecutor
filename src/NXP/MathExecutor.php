<?php

/**
 * This file is part of the MathExecutor package
 *
 * (c) Alexander Kiryukhin
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code
 */

namespace NXP;

use NXP\Classes\Calculator;
use NXP\Classes\CustomFunction;
use NXP\Classes\Operator;
use NXP\Classes\Token;
use NXP\Classes\Tokenizer;
use NXP\Exception\DivisionByZeroException;
use NXP\Exception\MathExecutorException;
use NXP\Exception\UnknownVariableException;
use ReflectionException;

/**
 * Class MathExecutor
 * @package NXP
 */
class MathExecutor
{
    /**
     * Available variables
     *
     * @var array<string, float|string>
     */
    protected array $variables = [];

    /**
     * @var callable|null
     */
    protected $onVarNotFound = null;

    /**
     * @var callable|null
     */
    protected $onVarValidation = null;

    /**
     * @var callable|null
     */
    protected $onNonNumeric = null;

    /**
     * @var array<string, Operator>
     */
    protected array $operators = [];

    /**
     * @var array<string, CustomFunction>
     */
    protected array $functions = [];

    /**
     * @var array<string, Token[]>
     */
    protected array $cache = [];

    /**
     * Largest result of a BCMath product or power, in digits (integer digits plus decimal places; 0 = no limit)
     */
    protected int $bcMathMaxDigits = 10000;

    /**
     * Base math operators
     */
    public function __construct()
    {
        $this->addDefaults();
    }

    public function __clone()
    {
        $this->addDefaults();
    }

    /**
     * Add operator to executor
     *
     */
    public function addOperator(Operator $operator) : self
    {
        $this->operators[$operator->operator] = $operator;

        return $this;
    }

    /**
     * Execute expression
     *
     * @throws Exception\IncorrectExpressionException
     * @throws Exception\UnknownOperatorException
     * @throws UnknownVariableException
     * @throws Exception\IncorrectBracketsException
     * @return int|float|string|null
     */
    public function execute(string $expression, bool $cache = true)
    {
        $cacheKey = $expression;

        if (! \array_key_exists($cacheKey, $this->cache)) {
            $tokens = (new Tokenizer($expression, $this->operators))->tokenize()->buildReversePolishNotation();

            if ($cache) {
                $this->cache[$cacheKey] = $tokens;
            }
        } else {
            $tokens = $this->cache[$cacheKey];
        }

        $calculator = new Calculator($this->functions, $this->operators);

        return $calculator->calculate($tokens, $this->variables, $this->onVarNotFound);
    }

    /**
     * Add function to executor
     *
     * @param string $name Name of function
     * @param callable|null $function Function
     *
     * @throws ReflectionException
     * @throws Exception\IncorrectNumberOfFunctionParametersException
     */
    public function addFunction(string $name, ?callable $function = null) : self
    {
        $this->functions[$name] = new CustomFunction($name, $function);

        return $this;
    }

    /**
     * Get all vars
     *
     * @return array<string, float|string>
     */
    public function getVars() : array
    {
        return $this->variables;
    }

    /**
     * Get a specific var
     *
     * @throws UnknownVariableException if VarNotFoundHandler is not set
     */
    public function getVar(string $variable) : mixed
    {
        if (! \array_key_exists($variable, $this->variables)) {
            if ($this->onVarNotFound) {
                return \call_user_func($this->onVarNotFound, $variable);
            }

            throw new UnknownVariableException("Variable ({$variable}) not set");
        }

        return $this->variables[$variable];
    }

    /**
     * Add variable to executor. To set a custom validator use setVarValidationHandler.
     *
     * @throws MathExecutorException if the value is invalid based on the default or custom validator
     */
    public function setVar(string $variable, mixed $value) : self
    {
        if ($this->onVarValidation) {
            \call_user_func($this->onVarValidation, $variable, $value);
        }

        $this->variables[$variable] = $value;

        return $this;
    }

    /**
     * Test to see if a variable exists
     *
     */
    public function varExists(string $variable) : bool
    {
        return \array_key_exists($variable, $this->variables);
    }

    /**
     * Add variables to executor
     *
     * @param array<string, float|int|string> $variables
     * @param bool $clear Clear previous variables
     * @throws \Exception
     */
    public function setVars(array $variables, bool $clear = true) : self
    {
        if ($clear) {
            $this->removeVars();
        }

        foreach ($variables as $name => $value) {
            $this->setVar($name, $value);
        }

        return $this;
    }

    /**
     * Define a method that will be invoked when a variable is not found.
     * The first parameter will be the variable name, and the returned value will be used as the variable value.
     *
     *
     */
    public function setVarNotFoundHandler(callable $handler) : self
    {
        $this->onVarNotFound = $handler;

        return $this;
    }

    /**
     * Define a validation method that will be invoked when a variable is set using setVar.
     * The first parameter will be the variable name, and the second will be the variable value.
     * Set to null to disable validation.
     *
     * @param ?callable $handler throws a MathExecutorException in case of an invalid variable
     *
     */
    public function setVarValidationHandler(?callable $handler) : self
    {
        $this->onVarValidation = $handler;

        return $this;
    }

    /**
     * Define a method that will be invoked when a non-numeric value reaches an operator that requires a number.
     * The first parameter will be the value, the second the name of the operator ('+', '/', 'uNeg', ...), and the
     * returned value will be used in place of the original one.
     *
     * The handler is only called for values that are neither numeric, null, boolean nor array, and only for the
     * operators that require a number: +, -, *, /, %, ^, uNeg, uPos, >, >=, < and <=. The operators with defined
     * string or boolean semantics (==, !=, &&, || and !) are never affected, and neither is the comparison of two
     * non-numeric values by an ordering operator, which stays a string comparison.
     *
     * Set to null (the default) to keep the standard behavior, where the value is handed to the operator untouched.
     *
     * @param ?callable $handler callable(mixed $value, string $operator): mixed
     *
     */
    public function setNonNumericHandler(?callable $handler) : self
    {
        $this->onNonNumeric = $handler;

        return $this;
    }

    /**
     * Remove variable from executor
     *
     */
    public function removeVar(string $variable) : self
    {
        unset($this->variables[$variable]);

        return $this;
    }

    /**
     * Remove all variables and the variable not found handler
     */
    public function removeVars() : self
    {
        $this->variables = [];
        $this->onVarNotFound = null;

        return $this;
    }

    /**
     * Get all registered operators to executor
     *
     * @return array<Operator> of operator class names
     */
    public function getOperators() : array
    {
        return $this->operators;
    }

    /**
     * Get all registered functions
     *
     * @return array<string, CustomFunction> containing callback and places indexed by
     *         function name
     */
    public function getFunctions() : array
    {
        return $this->functions;
    }

    /**
     * Remove a specific operator
     */
    public function removeOperator(string $operator) : self
    {
        unset($this->operators[$operator]);

        return $this;
    }

    /**
     * Set division and modulo by zero to return zero instead of throwing DivisionByZeroException
     */
    public function setDivisionByZeroIsZero() : self
    {
        $this->addOperator(new Operator('/', false, 180, function($a, $b) {
            $a = $this->normalizeOperand($a, '/');
            $b = $this->normalizeOperand($b, '/');

            return 0 == $b ? 0 : $a / $b;
        }));
        $this->addOperator(new Operator('%', false, 180, function($a, $b) {
            $a = $this->normalizeOperand($a, '%');
            $b = $this->normalizeOperand($b, '%');

            return 0 == $b ? 0 : $a % $b;
        }));

        return $this;
    }

    /**
     * Get cache array with tokens
     * @return array<string, Token[]>
     */
    public function getCache() : array
    {
        return $this->cache;
    }

    /**
     * Clear token's cache
     */
    public function clearCache() : self
    {
        $this->cache = [];

        return $this;
    }

    /**
     * Use BCMath for the basic operators
     *
     * @param int $scale number of decimal places
     * @param int $maxDigits largest result the * and ^ operators compute, in digits (integer digits plus decimal
     *        places). A larger product or power throws a MathExecutorException instead of running until the time or
     *        memory limit. 0 turns the limit off.
     */
    public function useBCMath(int $scale = 2, int $maxDigits = 10000) : self
    {
        \bcscale($scale);
        $this->bcMathMaxDigits = $maxDigits;
        $this->addOperator(new Operator('+', false, 170, function($a, $b) {
            $a = $this->normalizeOperand($a, '+');
            $b = $this->normalizeOperand($b, '+');

            return \bcadd($this->toBCMathNumber($a), $this->toBCMathNumber($b));
        }));
        $this->addOperator(new Operator('-', false, 170, function($a, $b) {
            $a = $this->normalizeOperand($a, '-');
            $b = $this->normalizeOperand($b, '-');

            return \bcsub($this->toBCMathNumber($a), $this->toBCMathNumber($b));
        }));
        $this->addOperator(new Operator('uNeg', false, 200, function($a) {
            $a = $this->normalizeOperand($a, 'uNeg');

            return \bcsub('0.0', $this->toBCMathNumber($a));
        }, true));
        $this->addOperator(new Operator('*', false, 180, function($a, $b) {
            $a = $this->normalizeOperand($a, '*');
            $b = $this->normalizeOperand($b, '*');
            $this->checkBCMathSize('*', $this->toBCMathNumber($a), $this->toBCMathNumber($b));

            return \bcmul($this->toBCMathNumber($a), $this->toBCMathNumber($b));
        }));
        $this->addOperator(new Operator('/', false, 180, function($a, $b) {
            /** @todo PHP8: Use throw as expression -> static fn($a, $b) => 0 == $b ? throw new DivisionByZeroException() : $a / $b */
            $a = $this->normalizeOperand($a, '/');
            $b = $this->normalizeOperand($b, '/');

            if (0 == $b) {
                throw new DivisionByZeroException();
            }

            return \bcdiv($this->toBCMathNumber($a), $this->toBCMathNumber($b));
        }));
        $this->addOperator(new Operator('^', true, 220, function($a, $b) {
            $a = $this->normalizeOperand($a, '^');
            $b = $this->normalizeOperand($b, '^');
            $this->checkBCMathSize('^', $this->toBCMathNumber($a), $this->toBCMathNumber($b));

            return \bcpow($this->toBCMathNumber($a), $this->toBCMathNumber($b));
        }));
        $this->addOperator(new Operator('%', false, 180, function($a, $b) {
            $a = $this->normalizeOperand($a, '%');
            $b = $this->normalizeOperand($b, '%');

            if (0 == $b) {
                throw new DivisionByZeroException();
            }

            return \bcmod($this->toBCMathNumber($a), $this->toBCMathNumber($b));
        }));

        return $this;
    }

    /**
     * Set default operands and functions
     * @throws ReflectionException
     */
    protected function addDefaults() : self
    {
        foreach ($this->defaultOperators() as $operator) {
            $this->addOperator($operator);
        }

        foreach ($this->defaultFunctions() as $name => $callable) {
            $this->addFunction($name, $callable);
        }

        $this->onVarValidation = [$this, 'defaultVarValidation'];
        $this->variables = $this->defaultVars();

        return $this;
    }

    /**
     * Get the default operators
     *
     * @return array<Operator>
     */
    protected function defaultOperators() : array
    {
        return [
          new Operator('+', false, 170, fn($a, $b) => $this->normalizeOperand($a, '+') + $this->normalizeOperand($b, '+')),
          new Operator('-', false, 170, fn($a, $b) => $this->normalizeOperand($a, '-') - $this->normalizeOperand($b, '-')),
          // unary positive token
          new Operator('uPos', false, 200, fn($a) => $this->normalizeOperand($a, 'uPos'), true),
          // unary minus token
          new Operator('uNeg', false, 200, fn($a) => 0 - $this->normalizeOperand($a, 'uNeg'), true),
          new Operator('*', false, 180, fn($a, $b) => $this->normalizeOperand($a, '*') * $this->normalizeOperand($b, '*')),
          new Operator('/', false, 180,
            function($a, $b) {
                /** @todo PHP8: Use throw as expression -> static fn($a, $b) => 0 == $b ? throw new DivisionByZeroException() : $a / $b */
                $a = $this->normalizeOperand($a, '/');
                $b = $this->normalizeOperand($b, '/');

                if (0 == $b) {
                    throw new DivisionByZeroException();
                }

                return $a / $b;
            }),
          new Operator('^', true, 220, fn($a, $b) => $this->normalizeOperand($a, '^') ** $this->normalizeOperand($b, '^')),
          new Operator('%', false, 180,
            function($a, $b) {
                $a = $this->normalizeOperand($a, '%');
                $b = $this->normalizeOperand($b, '%');

                if (0 == $b) {
                    throw new DivisionByZeroException();
                }

                return $a % $b;
            }),
          new Operator('&&', false, 100, static fn($a, $b) => $a && $b),
          new Operator('||', false, 90, static fn($a, $b) => $a || $b),
          new Operator('==', false, 140, static fn($a, $b) => \is_string($a) || \is_string($b) ? 0 == \strcmp((string)$a, (string)$b) : $a == $b),
          new Operator('!=', false, 140, static fn($a, $b) => \is_string($a) || \is_string($b) ? 0 != \strcmp((string)$a, (string)$b) : $a != $b),
          new Operator('>=', false, 150, function($a, $b) {
                [$a, $b] = $this->normalizeComparisonOperands($a, $b, '>=');

                return $a >= $b;
            }),
          new Operator('>', false, 150,
            function($a, $b) {
                [$a, $b] = $this->normalizeComparisonOperands($a, $b, '>');

                return $a > $b;
            }),
          new Operator('<=', false, 150,
            function($a, $b) {
                [$a, $b] = $this->normalizeComparisonOperands($a, $b, '<=');

                return $a <= $b;
            }),
          new Operator('<', false, 150,
            function($a, $b) {
                [$a, $b] = $this->normalizeComparisonOperands($a, $b, '<');

                return $a < $b;
            }),
          new Operator('!', false, 190, static fn($a) => ! $a),
        ];
    }

    /**
     * Gets the default functions as an array.  Key is function name
     * and value is the function as a closure.
     *
     * @return array<callable>
     */
    protected function defaultFunctions() : array
    {
        return [
          'abs' => static fn($arg) => \abs($arg),
          'acos' => static fn($arg) => \acos($arg),
          'acosh' => static fn($arg) => \acosh($arg),
          'arcsin' => static fn($arg) => \asin($arg),
          'arcctg' => static fn($arg) => M_PI / 2 - \atan($arg),
          'arccot' => static fn($arg) => M_PI / 2 - \atan($arg),
          'arccotan' => static fn($arg) => M_PI / 2 - \atan($arg),
          'arcsec' => static fn($arg) => \acos(1 / $arg),
          'arccosec' => static fn($arg) => \asin(1 / $arg),
          'arccsc' => static fn($arg) => \asin(1 / $arg),
          'arccos' => static fn($arg) => \acos($arg),
          'arctan' => static fn($arg) => \atan($arg),
          'arctg' => static fn($arg) => \atan($arg),
          'array' => static fn(...$args) => $args,
          'asin' => static fn($arg) => \asin($arg),
          'atan' => static fn($arg) => \atan($arg),
          'atan2' => static fn($arg1, $arg2) => \atan2($arg1, $arg2),
          'atanh' => static fn($arg) => \atanh($arg),
          'atn' => static fn($arg) => \atan($arg),
          'avg' => static function($arg1, ...$args) {
              if (\is_array($arg1)) {
                  if (0 === \count($arg1)) {
                      throw new \InvalidArgumentException('avg() must have at least one argument!');
                  }

                  return \array_sum($arg1) / \count($arg1);
              }

              $args = [$arg1, ...$args];

              return \array_sum($args) / \count($args);
          },
          'bindec' => static fn($arg) => \bindec($arg),
          'ceil' => static fn($arg) => \ceil($arg),
          'cos' => static fn($arg) => \cos($arg),
          'cosec' => static fn($arg) => 1 / \sin($arg),
          'csc' => static fn($arg) => 1 / \sin($arg),
          'cosh' => static fn($arg) => \cosh($arg),
          'ctg' => static fn($arg) => \cos($arg) / \sin($arg),
          'cot' => static fn($arg) => \cos($arg) / \sin($arg),
          'cotan' => static fn($arg) => \cos($arg) / \sin($arg),
          'cotg' => static fn($arg) => \cos($arg) / \sin($arg),
          'ctn' => static fn($arg) => \cos($arg) / \sin($arg),
          'decbin' => static fn($arg) => \decbin($arg),
          'dechex' => static fn($arg) => \dechex($arg),
          'decoct' => static fn($arg) => \decoct($arg),
          'deg2rad' => static fn($arg) => \deg2rad($arg),
          'exp' => static fn($arg) => \exp($arg),
          'expm1' => static fn($arg) => \expm1($arg),
          'floor' => static fn($arg) => \floor($arg),
          'fmod' => static fn($arg1, $arg2) => \fmod($arg1, $arg2),
          'hexdec' => static fn($arg) => \hexdec($arg),
          'hypot' => static fn($arg1, $arg2) => \hypot($arg1, $arg2),
          'if' => function($expr, $trueval, $falseval) {
              if (true === $expr || false === $expr) {
                  $exres = $expr;
              } else {
                  $exres = $this->execute($expr);
              }

              if ($exres) {
                  return $this->execute($trueval);
              }

              return $this->execute($falseval);
          },
          'intdiv' => static fn($arg1, $arg2) => \intdiv($arg1, $arg2),
          'ln' => static fn($arg1, $arg2 = M_E) => \log($arg1, $arg2),
          'lg' => static fn($arg) => \log10($arg),
          'log' => static fn($arg1, $arg2 = M_E) => \log($arg1, $arg2),
          'log10' => static fn($arg) => \log10($arg),
          'log1p' => static fn($arg) => \log1p($arg),
          'max' => static function($arg1, ...$args) {
              if (\is_array($arg1) && 0 === \count($arg1)) {
                  throw new \InvalidArgumentException('max() must have at least one argument!');
              }

              return \max(\is_array($arg1) ? $arg1 : [$arg1, ...$args]);
          },
          'median' => static function($arg1, ...$args) {
              if (\is_array($arg1)) {
                  if (0 === \count($arg1)) {
                      throw new \InvalidArgumentException('Array must contain at least one element!');
                  }

                  $finalArgs = $arg1;
              } else {
                  $finalArgs = [$arg1, ...$args];
              }

              $count = \count($finalArgs);
              \sort($finalArgs);
              $index = (int)\floor($count / 2);

              return ($count & 1) ? $finalArgs[$index] : ($finalArgs[$index - 1] + $finalArgs[$index]) / 2;
          },
          'min' => static function($arg1, ...$args) {
              if (\is_array($arg1) && 0 === \count($arg1)) {
                  throw new \InvalidArgumentException('min() must have at least one argument!');
              }

              return \min(\is_array($arg1) ? $arg1 : [$arg1, ...$args]);
          },
          'octdec' => static fn($arg) => \octdec($arg),
          'pi' => static fn() => M_PI,
          'pow' => static fn($arg1, $arg2) => $arg1 ** $arg2,
          'rad2deg' => static fn($arg) => \rad2deg($arg),
          'round' => static fn($num, int $precision = 0) => \round($num, $precision),
          'sin' => static fn($arg) => \sin($arg),
          'sinh' => static fn($arg) => \sinh($arg),
          'sec' => static fn($arg) => 1 / \cos($arg),
          'sqrt' => static fn($arg) => \sqrt($arg),
          'tan' => static fn($arg) => \tan($arg),
          'tanh' => static fn($arg) => \tanh($arg),
          'tn' => static fn($arg) => \tan($arg),
          'tg' => static fn($arg) => \tan($arg)
        ];
    }

    /**
     * Returns the default variables names as key/value pairs
     *
     * @return array<string, float>
     */
    protected function defaultVars() : array
    {
        return [
          'pi' => 3.14159265359,
          'e' => 2.71828182846
        ];
    }

    /**
     * Hands a value that is about to be used by an operator requiring a number to the non-numeric handler, when one
     * has been set with setNonNumericHandler and the value is neither numeric, null, boolean nor array.
     *
     * @return mixed the value returned by the handler, or the original value when no handler applies
     */
    protected function normalizeOperand(mixed $value, string $operator) : mixed
    {
        if (null === $this->onNonNumeric || null === $value || \is_bool($value) || \is_numeric($value) || \is_array($value)) {
            return $value;
        }

        return \call_user_func($this->onNonNumeric, $value, $operator);
    }

    /**
     * Refuses a BCMath product or power whose result would be larger than the limit set with useBCMath().
     *
     * bcmul() and bcpow() take time that grows with the square of the number of digits, and they are the only
     * operators that make numbers much larger than their operands. Capping their results keeps every number in an
     * expression near the limit, so each operation stays fast. Capping only ^ is not enough: many powers just under
     * the limit, multiplied together, grow without bound as well. Values that are not plain decimal numbers are left
     * to BCMath, which reports them as before.
     *
     * @throws MathExecutorException if the estimated size of the result is larger than the limit
     */
    protected function checkBCMathSize(string $operator, string $a, string $b) : void
    {
        if ($this->bcMathMaxDigits <= 0) {
            return;
        }

        $first = $this->splitBCMathNumber($a);

        if (null === $first) {
            return;
        }

        if ('*' === $operator) {
            $second = $this->splitBCMathNumber($b);

            if (null === $second) {
                return;
            }

            // A product has at most as many digits as its two operands together
            $estimate = (float)$this->countBCMathDigits($first) + $this->countBCMathDigits($second);
        } else {
            if (! \preg_match('/^[+-]?(\d+)(?:\.0*)?$/', $b, $exponentParts)) {
                return;
            }

            // A whole 0 or 1 stays 0 or 1 for any exponent
            if ('' === $first[1] && ('' === $first[0] || '1' === $first[0])) {
                return;
            }

            $exponentDigits = \ltrim($exponentParts[1], '0');

            // An exponent of 0 or 1 does not grow the base
            if ('' === $exponentDigits || '1' === $exponentDigits) {
                return;
            }

            // A power has about |exponent| times as many digits as its base; a negative exponent costs the same
            $estimate = (float)$exponentDigits * $this->countBCMathDigits($first);
        }

        if ($estimate > $this->bcMathMaxDigits) {
            throw new MathExecutorException(\sprintf('Result too large for BCMath (about %.0f digits, limit %d)', $estimate, $this->bcMathMaxDigits));
        }
    }

    /**
     * Applies the non-numeric handler to the operands of an ordering operator.
     *
     * Comparing two values that are both non-numeric is a string comparison, which is meaningful and consistent
     * with == and !=, so it is left untouched. The handler is only applied when the other side is a number, the
     * case where PHP would otherwise compare that number as a string.
     *
     * @return array{mixed, mixed} the operands to compare
     */
    protected function normalizeComparisonOperands(mixed $a, mixed $b, string $operator) : array
    {
        if (null === $this->onNonNumeric || (! \is_numeric($a) && ! \is_numeric($b))) {
            return [$a, $b];
        }

        return [$this->normalizeOperand($a, $operator), $this->normalizeOperand($b, $operator)];
    }

    /**
     * Default variable validation, ensures that the value is a scalar or array.
     * @throws MathExecutorException if the value is not a scalar
     */
    protected function defaultVarValidation(string $variable, mixed $value) : void
    {
        if (! \is_scalar($value) && ! \is_array($value) && null !== $value) {
            $type = \gettype($value);

            throw new MathExecutorException("Variable ({$variable}) type ({$type}) is not scalar or array!");
        }
    }

    /**
     * Writes an operand the way BCMath reads numbers, without an exponent: PHP turns the float 0.00001 into the string
     * 1.0E-5. Exponents outside the range of a float are left to BCMath, which reports them.
     */
    private function toBCMathNumber(mixed $value) : string
    {
        $number = "{$value}";

        if (! \preg_match('/^([+-]?)(\d*)\.?(\d*)e([+-]?\d+)$/i', $number, $parts) || \abs((int)$parts[4]) > 324) {
            return $number;
        }

        [, $sign, $integer, $decimals] = $parts;
        $exponent = (int)$parts[4];

        if ($exponent < 0) {
            $integer = \str_pad($integer, 1 - $exponent, '0', STR_PAD_LEFT);
            $decimals = \substr($integer, $exponent) . $decimals;
            $integer = \substr($integer, 0, $exponent);
        } else {
            $decimals = \str_pad($decimals, $exponent + 1, '0');
            $integer .= \substr($decimals, 0, $exponent);
            $decimals = \substr($decimals, $exponent);
        }

        return "{$sign}{$integer}.{$decimals}";
    }

    /**
     * Splits a plain decimal number into its integer digits (without leading zeros) and its decimal places
     *
     * @return array{string, string}|null null if the value is not a plain decimal number
     */
    private function splitBCMathNumber(string $value) : ?array
    {
        if (! \preg_match('/^[+-]?(\d*)(?:\.(\d*))?$/', $value, $parts)) {
            return null;
        }

        return [\ltrim($parts[1], '0'), $parts[2] ?? ''];
    }

    /**
     * @param array{string, string} $number integer digits and decimal places from splitBCMathNumber()
     */
    private function countBCMathDigits(array $number) : int
    {
        return \max(1, \strlen($number[0]) + \strlen($number[1]));
    }
}
