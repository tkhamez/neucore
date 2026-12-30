<?php

declare(strict_types=1);

namespace Neucore;

use OpenApi\Spec as OAS;

#[OAS\Info(
    title: NEUCORE_NAME . " API",
    description: "Client library of " . NEUCORE_NAME . " API",
    version: NEUCORE_VERSION,
)]
#[OAS\Server(url: "https://localhost/api")]
class Api
{
    public const DATE_FORMAT = 'Y-m-d\TH:i:s\Z';

    public const MAIL_OK = 'OK';
    public const MAIL_ERROR_BLOCKED = 'Blocked';
    public const MAIL_ERROR_CSPA = 'CSPA charge > 0'; // CSPA = CONCORD Spam Protection Act
}
