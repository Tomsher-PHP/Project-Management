<?php

return [
    'customer_import_modules' => [
        'customers' => [
            'label' => 'Customers',
            'description' => 'Bulk create or update customers using an Excel file.',
            'permission' => ['customer.create', 'customer.edit'],
            'view_partial' => '',
            'template_path' => '',
            'template_filename' => '',
            'handler_class' => null,
            'validator_class' => null,
            'result_columns' => [],
            'enabled' => false,
        ],
        'customer_mapping_import' => [
            'label' => 'Customer Mapping Import',
            'description' => 'Connect existing PMS customers with their corresponding customer records in external applications through a bulk Excel import.',
            'permission' => ['customer.create', 'customer.edit'],
            'view_partial' => 'customers.import.partials.customer-mapping',
            'template_path' => 'assets/templates/Customer_import/mapping/bulk-customer-mapping-import-template.xlsx',
            'template_filename' => 'bulk-customer-mapping-import-template.xlsx',
            'handler_class' => null,
            'validator_class' => null,
            'result_columns' => [],
            'enabled' => true,
        ],
    ],
];
