<?php declare(strict_types=1);
namespace Web\Presenters;

// No external operation has a verified client authentication contract yet.
\Utilities\Access::deny(403);
