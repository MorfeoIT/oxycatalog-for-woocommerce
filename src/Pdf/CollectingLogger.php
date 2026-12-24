<?php
/**
 * Catches what the PDF engine says while it works.
 *
 * @package Oxysoft\OxyCatalog
 */

declare(strict_types=1);

namespace Oxysoft\OxyCatalog\Pdf;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;

/**
 * A logger that keeps the complaints and throws away the chatter.
 *
 * The engine reports a picture it could not read by logging it and carrying on. For a
 * catalogue that is the right behaviour — one unreadable thumbnail must not cost
 * the other eight hundred — but only if somebody is listening. Without this, a
 * shop whose images are all AVIF would get a catalogue with no photographs and
 * no indication that anything had gone wrong.
 *
 * Everything below `warning` is dropped, and that is the point rather than an
 * economy. mPDF logs at debug level for every file it opens and every timing it
 * takes: a perfect render produces half a dozen of them, and a screen that
 * reports "6 warnings" after a flawless catalogue teaches people to ignore it.
 */
final class CollectingLogger extends AbstractLogger {

	/**
	 * The levels worth keeping, as PSR-3 names them.
	 *
	 * @var list<string>
	 */
	private const KEPT = array(
		LogLevel::WARNING,
		LogLevel::ERROR,
		LogLevel::CRITICAL,
		LogLevel::ALERT,
		LogLevel::EMERGENCY,
	);

	/**
	 * How many messages to keep the text of.
	 *
	 * A catalogue with a thousand unreadable pictures would otherwise fill memory
	 * with a thousand near-identical strings. The count keeps going; it is the
	 * text that stops.
	 */
	private const LIMIT = 50;

	/**
	 * What has been said, newest last.
	 *
	 * @var list<string>
	 */
	private array $messages = array();

	/**
	 * How many complaints arrived, including any past the limit.
	 *
	 * @var int
	 */
	private int $count = 0;

	/**
	 * Keep a message, if it is worth keeping.
	 *
	 * @param mixed                $level   Severity, as PSR-3 names them.
	 * @param string|Stringable    $message What happened.
	 * @param array<string, mixed> $context Values the message refers to.
	 * @return void
	 */
	public function log( $level, string|Stringable $message, array $context = array() ): void {
		if ( ! in_array( (string) $level, self::KEPT, true ) ) {
			return;
		}

		++$this->count;

		if ( count( $this->messages ) >= self::LIMIT ) {
			return;
		}

		$this->messages[] = sprintf( '[%s] %s', (string) $level, (string) $message );
	}

	/**
	 * What went wrong.
	 *
	 * @return list<string>
	 */
	public function messages(): array {
		return $this->messages;
	}

	/**
	 * How many things went wrong in total.
	 *
	 * @return int
	 */
	public function count(): int {
		return $this->count;
	}

	/**
	 * Forget everything, before a new document.
	 *
	 * @return void
	 */
	public function reset(): void {
		$this->messages = array();
		$this->count    = 0;
	}
}
