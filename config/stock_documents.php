<?php

/*
 | Stock operation document types (StockDocumentController / StockDocumentService).
 |
 | workflow:  post      draft → posted                                  (receipt, issue)
 |            approve   draft → submitted → posted (on approval)        (opening, adjustment)   maker-checker
 |            transfer  draft → dispatched → received | short           (transfer)
 |            count     draft → counting → submitted → posted           (count)                 maker-checker
 |
 | permissions: create (draft, edit lines, submit/post/dispatch), approve, receive (transfer).
 */
return [

    'types' => [
        'receipt' => [
            'singular'    => 'Goods received note',
            'plural'      => 'Goods received',
            'short'       => 'GRN',
            'prefix'      => 'GRN',
            'icon'        => 'download',
            'workflow'    => 'post',
            'description' => 'Stock arriving from a supplier — against an approved LPO, or (with permission) without one.',
            'permissions' => ['create' => 'stock.receive'],
        ],
        'transfer' => [
            'singular'    => 'Stock transfer',
            'plural'      => 'Transfers',
            'short'       => 'Transfer',
            'prefix'      => 'TRF',
            'icon'        => 'truck',
            'workflow'    => 'transfer',
            'description' => 'Move stock between warehouses/branches. Dispatch puts it in transit; the destination confirms what arrived.',
            'permissions' => ['create' => 'stock.transfer', 'receive' => 'stock.transfer_receive'],
        ],
        'adjustment' => [
            'singular'    => 'Stock adjustment',
            'plural'      => 'Adjustments',
            'short'       => 'Adjustment',
            'prefix'      => 'ADJ',
            'icon'        => 'sliders',
            'workflow'    => 'approve',
            'description' => 'Increase, decrease or change the status of stock (e.g. quarantine → available). Approved by someone else within their limit.',
            'permissions' => ['create' => 'stock.adjust', 'approve' => 'stock.adjust_approve'],
        ],
        'count' => [
            'singular'    => 'Stock count',
            'plural'      => 'Stock counts',
            'short'       => 'Count',
            'prefix'      => 'CNT',
            'icon'        => 'layers',
            'workflow'    => 'count',
            'description' => 'Cycle counts and stocktakes. System quantities are frozen when counting starts; approved variances post as gains/losses.',
            'permissions' => ['create' => 'stock.count', 'approve' => 'stock.count_approve'],
        ],
        'issue' => [
            'singular'    => 'Stock issue',
            'plural'      => 'Issues',
            'short'       => 'Issue',
            'prefix'      => 'ISS',
            'icon'        => 'send',
            'workflow'    => 'post',
            'description' => 'Stock leaving for the workshop, internal use, warranty or samples (sales will issue automatically once Orders/Invoicing are live).',
            'permissions' => ['create' => 'stock.issue'],
        ],
        'opening' => [
            'singular'    => 'Opening stock',
            'plural'      => 'Opening stock',
            'short'       => 'Opening',
            'prefix'      => 'OPN',
            'icon'        => 'archive',
            'workflow'    => 'approve',
            'description' => 'One-off starting quantities and costs at go-live (M049). Approved by a second person; disabled after cutover.',
            'permissions' => ['create' => 'stock.opening', 'approve' => 'stock.opening_approve'],
        ],
    ],

];
