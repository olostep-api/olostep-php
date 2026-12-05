<?php

declare(strict_types=1);

// Usage: OLOSTEP_API_KEY=... php examples/resume-batch.php EXISTING_BATCH_ID
// Waits for a batch that your application saved, counts its failed items, and retrieves the content of up to ten
// completed items. It never creates or resubmits a batch. A deadline, also one that ends during a read, exits with 75 so
// that a scheduler can try again later. With Composer, require vendor/autoload.php instead.
require __DIR__ . '/../autoload.php';

use Olostep\{BatchItemsQuery, Client, PollingException, PollingStopReason, RetrieveQuery, SDKException};

const EXIT_USAGE = 2;
const EXIT_TEMPORARY_FAILURE = 75;
const MAX_PAGES = 20;
const PAGE_SIZE = 100;
const RETRIEVAL_LIMIT = 10;
const WAIT_SECONDS = 120.0;
const POLL_SECONDS = 2.0;

$batch_id = $argv[1] ?? null;
if (!is_string($batch_id) || $batch_id === '') {
    fwrite(STDERR, "Usage: php examples/resume-batch.php EXISTING_BATCH_ID\n");
    exit(EXIT_USAGE);
}

try {
    $client = new Client();
    $client->batches->wait($batch_id, deadline: WAIT_SECONDS, interval: POLL_SECONDS);

    // A completed batch can contain failed items. Without a status filter, the API returns only completed items, so count
    // failed items with the failed filter.
    $failed_count = 0;
    foreach ($client->batches->pages($batch_id, new BatchItemsQuery(status: BatchItemsQuery::STATUS_FAILED, limit: PAGE_SIZE), MAX_PAGES) as $page) {
        $failed_count += count($page->data()->items);
    }
    echo json_encode(['failed_items' => $failed_count], JSON_THROW_ON_ERROR) . PHP_EOL;

    $retrieved = 0;
    $missing_ids = 0;
    $completed = new BatchItemsQuery(status: BatchItemsQuery::STATUS_COMPLETED, limit: PAGE_SIZE);
    foreach ($client->batches->pages($batch_id, $completed, MAX_PAGES) as $page) {
        foreach ($page->data()->items as $item) {
            if ($item->retrieve_id === '') {
                $missing_ids++;
                continue;
            }
            // Retrieving content is a separate GET. Hosted URLs are not fetched.
            $content = $client->retrieve(new RetrieveQuery($item->retrieve_id, ['markdown']));
            echo json_encode([
                'retrieve_id' => $item->retrieve_id,
                'has_inline_markdown' => $content->data()->markdown_content !== null,
                'has_hosted_markdown' => $content->data()->markdown_hosted_url !== null,
            ], JSON_THROW_ON_ERROR) . PHP_EOL;
            if (++$retrieved >= RETRIEVAL_LIMIT) {
                echo 'Retrieved ' . RETRIEVAL_LIMIT . ' items; the remaining completed items were not fetched.' . PHP_EOL;
                break 2;
            }
        }
    }
    if ($missing_ids > 0) {
        fwrite(STDERR, "$missing_ids completed items had no retrieve_id; inspect the raw page responses.\n");
        exit(1);
    }
} catch (InvalidArgumentException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
} catch (PollingException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    fwrite(STDERR, "Keep the saved batch ID and wait again later. Nothing was cancelled or created.\n");
    exit($error->reason === PollingStopReason::Deadline ? EXIT_TEMPORARY_FAILURE : 1);
} catch (SDKException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    fwrite(STDERR, "The read was incomplete. Resume from the saved batch ID after you check the failure.\n");
    exit(1);
}
