<?php

declare(strict_types=1);

// Search: queries, categories, zero data retention, and results.

use Olostep\{Client, CompanySearchParameters, InvalidResponseException, PeopleSearchParameters, SearchCategory, SearchRequest};

$tests = [];
$tests['search/query-wire-and-results'] = static function (): void {
    $transport = new FakeTransport([valid('search', ['id' => 'search_1', 'result' => ['links' => [['url' => 'https://example.com', 'new_field' => 1]]]])]);
    $client = new Client('fixture-key', transport: $transport);
    $result = $client->searches->create(new SearchRequest('old', include_domains: []));
    $call = $transport->calls[0];
    ok($call->method === 'POST' && str_ends_with($call->url, '/v1/searches'));
    ok($call->headers()['Authorization'] === 'Bearer fixture-key');
    ok($call->body() === '{"query":"old","include_domains":[]}', 'Unexpected search body: ' . $call->body());
    ok($result->data()->links[0]->new_field === 1);
};
$tests['search/invalid-before-transport'] = static function (): void {
    foreach ([
        fn () => new SearchRequest(),
        fn () => new SearchRequest(''),
        fn () => new SearchRequest('q', limit: 0),
        fn () => new SearchRequest('q', scrape_options: ['timeout' => 0]),
        fn () => new SearchRequest('q', scrape_options: ['timeout' => '5']),
        fn () => new SearchRequest('q', scrape_options: ['remove_css_selectors' => ['.ad']]),
    ] as $index => $request) {
        rejectedBeforeTransport(fn (Client $c) => $c->searches->create($request()), "search request $index");
    }
};
$tests['search/empty-query-is-refused-for-every-category'] = static function (): void {
    $categories = [
        'no category' => null,
        'any' => SearchCategory::any(),
        'people with parameters' => SearchCategory::people(new PeopleSearchParameters(job_title: 'Engineer')),
        'companies with parameters' => SearchCategory::companies(new CompanySearchParameters(name: 'Firm')),
        'people without parameters' => SearchCategory::people(),
    ];
    foreach (['', ' ', "\t\n"] as $query) {
        foreach ($categories as $label => $category) {
            $error = null;
            try {
                new SearchRequest($query, category: $category);
            } catch (InvalidArgumentException $caught) {
                $error = $caught;
            }
            ok($error !== null && str_contains($error->getMessage(), 'must not be empty or blank'), "A blank query was accepted for $label.");
        }
    }
    // A people or companies search without a query leaves the field out of the body.
    $transport = new FakeTransport([valid('search', ['query' => ''])]);
    (new Client('key', transport: $transport))->searches->create(new SearchRequest(category: SearchCategory::companies(new CompanySearchParameters(name: 'Firm'))));
    ok($transport->calls[0]->body() === '{"category":{"type":"companies","parameters":{"name":"Firm"}}}', 'Unexpected body: ' . $transport->calls[0]->body());
};
$tests['search/zero-data-retention'] = static function (): void {
    $transport = new FakeTransport([valid('search', ['query' => '[redacted]', 'result' => ['json_content' => '{}', 'json_hosted_url' => null]]), valid('search')]);
    $client = new Client('key', transport: $transport);
    $result = $client->searches->create(new SearchRequest('private question', zero_data_retention: true));
    ok($transport->calls[0]->body() === '{"query":"private question","zero_data_retention":true}', 'Unexpected body: ' . $transport->calls[0]->body());
    ok($result->data()->query === '[redacted]' && $result->data()->result?->json_content === '{}');
    $client->searches->create(new SearchRequest('q', scrape_options: ['timeout' => 5], storage: [], zero_data_retention: false));
    ok($transport->calls[1]->body() === '{"query":"q","scrape_options":{"timeout":5},"storage":{},"zero_data_retention":false}', 'Unexpected body: ' . $transport->calls[1]->body());
    foreach ([
        'with storage' => fn () => new SearchRequest('q', storage: [], zero_data_retention: true),
        'with scrape_options' => fn () => new SearchRequest('q', scrape_options: [], zero_data_retention: true),
        'through extra' => fn () => json_encode(new SearchRequest('q', zero_data_retention: false, extra: ['zero_data_retention' => 'yes']), JSON_THROW_ON_ERROR),
    ] as $label => $request) {
        rejectedBeforeTransport(fn (Client $c) => $c->searches->create($request()), "zero_data_retention $label");
    }
};
$tests['search/category-wire-and-results'] = static function (): void {
    $cases = [
        [new SearchRequest('example query'), '{"query":"example query"}'],
        [new SearchRequest('news', category: SearchCategory::any()), '{"query":"news","category":{"type":"any"}}'],
        [new SearchRequest('firms', category: SearchCategory::companies()), '{"query":"firms","category":{"type":"companies"}}'],
        [new SearchRequest(category: SearchCategory::people(new PeopleSearchParameters())), '{"category":{"type":"people","parameters":{}}}'],
        [
            new SearchRequest(include_domains: [], category: SearchCategory::people(new PeopleSearchParameters(job_title: 'Engineer', location: ' ', years_of_experience: 0))),
            '{"include_domains":[],"category":{"type":"people","parameters":{"job_title":"Engineer","location":" ","years_of_experience":0}}}',
        ],
        [
            new SearchRequest('firms', category: SearchCategory::companies(new CompanySearchParameters(size: 9007199254740991, revenue_usd: 0))),
            '{"query":"firms","category":{"type":"companies","parameters":{"size":9007199254740991,"revenue_usd":0}}}',
        ],
    ];

    foreach ($cases as [$request, $body]) {
        $result = ['people' => [['name' => 'Ada', 'new_field' => 1]], 'companies' => [['name' => 'Firm']], 'parameters' => ['revenue_usd' => 0, 'job_title' => 'Engineer']];
        $transport = new FakeTransport([valid('search', ['id' => 'search_1', 'result' => $result])]);
        $client = new Client('fixture-key', transport: $transport);
        $response = $client->searches->create($request);
        $call = $transport->calls[0];
        ok($call->method === 'POST' && str_ends_with($call->url, '/v1/searches'));
        ok($call->headers()['Authorization'] === 'Bearer fixture-key');
        ok($call->body() === $body, 'Unexpected category body: ' . $call->body());
        ok($response->data()->people[0]->new_field === 1);
        ok($response->data()->companies[0]->name === 'Firm' && $response->data()->parameters?->revenue_usd === 0);
    }
};
$tests['search/invalid-category-before-transport'] = static function (): void {
    foreach ([
        fn () => new SearchRequest(category: SearchCategory::any()),
        fn () => new SearchRequest(category: SearchCategory::people()),
        fn () => new SearchRequest(category: SearchCategory::companies()),
        fn () => new SearchRequest(category: SearchCategory::people(new PeopleSearchParameters(job_title: ''))),
        fn () => new SearchRequest(category: SearchCategory::people(new PeopleSearchParameters(years_of_experience: 9007199254740992))),
        fn () => new SearchRequest(category: SearchCategory::companies(new CompanySearchParameters(size: 0))),
        fn () => new SearchRequest(category: SearchCategory::companies(new CompanySearchParameters(revenue_usd: -1))),
    ] as $index => $request) {
        rejectedBeforeTransport(fn (Client $c) => $c->searches->create($request()), "category request $index");
    }
};
$tests['search/people-search-lookup-returns-404'] = static function (): void {
    // On 2 December 2026, GET /v1/searches/{id} answered 404 for people and companies searches. Keep the create result.
    $people = [['name' => 'Ada', 'job_title' => 'Engineer']];
    $transport = new FakeTransport([
        valid('search', ['id' => 'search_people', 'query' => '', 'result' => ['people' => $people, 'parameters' => ['job_title' => 'Engineer']]]),
        response('{"object":"error","code":"not_found","title":"Search not found"}', 404),
    ]);
    $client = new Client('key', transport: $transport);
    $created = $client->searches->create(new SearchRequest(category: SearchCategory::people(new PeopleSearchParameters(job_title: 'Engineer'))));
    ok($transport->calls[0]->body() === '{"category":{"type":"people","parameters":{"job_title":"Engineer"}}}', 'Unexpected body: ' . $transport->calls[0]->body());
    ok($created->data()->query === '' && $created->data()->people[0]->name === 'Ada');
    $error = throws(Olostep\APIException::class, fn () => $client->searches->get($created->data()->id));
    ok($error->status === 404 && $error->apiCode() === 'not_found' && count($transport->calls) === 2);
};
$tests['search/malformed-category-rows'] = static function (): void {
    $client = new Client('key', transport: new FakeTransport([valid('search', ['result' => ['people' => ['not an object']]])]));
    throws(InvalidResponseException::class, fn () => $client->searches->get('s'));
};

return $tests;
