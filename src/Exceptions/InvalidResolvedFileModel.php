<?php

namespace Slimani\MediaManager\Exceptions;

use UnexpectedValueException;

/**
 * Reports an invalid value returned by the configured file resolver.
 */
class InvalidResolvedFileModel extends UnexpectedValueException {}
