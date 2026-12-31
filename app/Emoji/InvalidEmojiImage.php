<?php

namespace App\Emoji;

use RuntimeException;

/**
 * An upload that can't become a Custom Emoji. The message is translated and
 * meant for the Administrator.
 */
class InvalidEmojiImage extends RuntimeException {}
