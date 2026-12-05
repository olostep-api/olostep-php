<?php

declare(strict_types=1);

namespace Olostep;

/** Pagination stopped before the last page: a repeated cursor, or a cursor left after max_pages. */
final class PaginationException extends SDKException
{
}
