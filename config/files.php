<?php

return [

    /*
     | Top-level folders inside <project-root>/files that anyone may fetch through
     | GET /files/{path}. Everything else is private: serve it from the owning
     | module's controller via App\Services\Files\FileServer after a permission check.
     */
    'public' => [
        'branding',
        'products',        // product images (catalogue photos are not confidential; product-docs/ stays private)
    ],

    // Browser cache lifetime for public files (uploads use random names, so URLs never change content).
    'max_age' => 31536000,

];
