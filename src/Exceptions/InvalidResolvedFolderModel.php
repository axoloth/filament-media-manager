<?php

namespace Slimani\MediaManager\Exceptions;

use UnexpectedValueException;

/**
 * Reports an invalid value returned by the configured folder resolver.
 */
class InvalidResolvedFolderModel extends UnexpectedValueException {}
