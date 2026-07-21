<?php

namespace Slimani\MediaManager\Exceptions;

use RuntimeException;

/**
 * Rejects a media selection when every supplied identifier cannot be resolved.
 */
class UnresolvableMediaSelection extends RuntimeException {}
