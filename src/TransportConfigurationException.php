<?php

declare(strict_types=1);

namespace Olostep;

/** The default transport cannot run, for example because ext-curl is missing. Nothing was sent. */
final class TransportConfigurationException extends SDKException
{
}
