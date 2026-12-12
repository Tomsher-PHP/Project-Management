<?php

return [
    'customer_import_modules' => [
        'customers' => [
            'label' => 'Customers',
            'description' => 'Bulk create or update customers using an Excel file.',
            'permission' => ['customer.create', 'customer.edit'],
            'view_partial' => '',
            'template_path' => 'assets/templates/Customer_import/bulk-customers-import-template.xlsx',
            'template_filename' => 'bulk-customers-import-template.xlsx',
            'handler_class' => null,
            'validator_class' => null,
            'result_columns' => [],
            'enabled' => true,
        ],
        'customer_mapping_import' => [
            'label' => 'Customer Mapping Import',
            'description' => 'Connect existing PMS customers with their corresponding customer records in external applications through a bulk Excel import.',
            'permission' => ['customer.create', 'customer.edit'],
            'view_partial' => 'customers.import.partials.customer-mapping',
            'template_path' => 'assets/templates/Customer_import/mapping/bulk-customer-mapping-import-template.xlsx',
            'template_filename' => 'bulk-customer-mapping-import-template.xlsx',
            'handler_class' => \App\Services\CustomerMappingImportHandler::class,
            'validator_class' => \App\Services\CustomerMappingImportValidator::class,
            'result_columns' => [
                'api_key_id' => 'api_key_id',
                'pms_customer_code' => 'pms_customer_code',
                'Customer Name' => 'customer_name',
                'external_code' => 'external_code',
                'external_id' => 'external_id',
            ],
            'enabled' => true,
        ],
    ],
];
