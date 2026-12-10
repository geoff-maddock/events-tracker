<?php

namespace App\Services\Outreach;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

/**
 * A response sink that keeps at most `cap` bytes. When more arrives it keeps
 * the first `cap` bytes, records the overflow and refuses the write, which
 * makes curl abort the transfer at once: the cap is enforced while the body
 * is read, whatever Content-Length said (or did not say).
 */
final class CappedSink implements StreamInterface
{
    use StreamDecoratorTrait;

    private StreamInterface $stream;

    private int $written = 0;

    private bool $overflowed = false;

    public function __construct(private readonly int $cap)
    {
        $this->stream = Utils::streamFor(Utils::tryFopen('php://temp', 'w+'));
    }

    public function write(string $string): int
    {
        $room = $this->cap - $this->written;

        if (strlen($string) > $room) {
            $this->overflowed = true;

            if ($room > 0) {
                $this->written += $this->stream->write(substr($string, 0, $room));
            }

            // a short write tells curl to stop the transfer
            return 0;
        }

        $length = $this->stream->write($string);
        $this->written += $length;

        return $length;
    }

    /** True when the body was longer than the cap (and was cut off). */
    public function overflowed(): bool
    {
        return $this->overflowed;
    }

    /** The bytes kept, at most the cap. */
    public function contents(): string
    {
        $this->stream->rewind();

        return $this->stream->getContents();
    }
}
