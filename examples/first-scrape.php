<?php

declare(strict_types=1);

// Sends one scrape request and prints the Markdown. It reads the API key from OLOSTEP_API_KEY and makes one billable
// request. With Composer, require vendor/autoload.php instead.
require __DIR__ . '/../autoload.php';

use Olostep\{APIException, Client, InvalidResponseException, ScrapeRequest, TransportConfigurationException, TransportException};

try {
    $client = new Client();
    $response = $client->scrapes->create(new ScrapeRequest(
        url_to_scrape: 'https://example.com',
        formats: ['markdown'],
    ));
    echo $response->data()->result->markdown_content ?? 'No inline Markdown was returned; inspect the result object.';
    echo PHP_EOL;
} catch (InvalidArgumentException $error) {
    // A missing API key or an invalid argument. Nothing was sent.
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
} catch (TransportConfigurationException $error) {
    // The default transport needs ext-curl. Nothing was sent.
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
} catch (APIException $error) {
    // The message holds only the HTTP status. The raw body and the headers need redaction before you log them.
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
} catch (InvalidResponseException $error) {
    // The scrape may exist even though the response breaks the API contract. $error->rawBody() can hold its ID.
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
} catch (TransportException $error) {
    // The server may have created the scrape anyway. Do not replay the request blindly.
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
