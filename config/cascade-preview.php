<?php

declare(strict_types=1);

return [
    // Maximum distinct affected rows, including the selected record.
    'max_rows' => 10000,

    // Includes server inspection, metadata reads, and row discovery queries.
    'max_queries' => 1000,

    // Maximum cascade edges along any reachable schema path (0–15).
    'max_depth' => 15,

    // Maximum parent primary keys bound in a single query (1–1000).
    'batch_size' => 500,
];
