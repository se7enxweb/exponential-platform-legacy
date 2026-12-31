<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
return [
    'ezrole' => [
        ['id' => '105', 'is_new' => '0', 'name' => 'fourth', 'value' => '', 'version' => '0'],
        ['id' => '104', 'is_new' => '0', 'name' => 'third', 'value' => '', 'version' => '0'],
        ['id' => '103', 'is_new' => '0', 'name' => 'first', 'value' => '', 'version' => '101'],
        ['id' => '102', 'is_new' => '0', 'name' => 'second', 'value' => '', 'version' => '0'],
        ['id' => '101', 'is_new' => '0', 'name' => 'first', 'value' => '', 'version' => '0'],
    ],
    'ezuser_role' => [
        ['contentobject_id' => '303', 'id' => '413', 'limit_identifier' => '', 'limit_value' => '', 'role_id' => '105'],
        ['contentobject_id' => '303', 'id' => '412', 'limit_identifier' => '', 'limit_value' => '', 'role_id' => '104'],
        ['contentobject_id' => '304', 'id' => '411', 'limit_identifier' => '', 'limit_value' => '', 'role_id' => '104'],
        ['contentobject_id' => '301', 'id' => '402', 'limit_identifier' => '', 'limit_value' => '', 'role_id' => '102'],
        ['contentobject_id' => '302', 'id' => '401', 'limit_identifier' => '', 'limit_value' => '', 'role_id' => '101'],
    ],
    'ezpolicy' => [
        ['id' => '204', 'function_name' => '*', 'module_name' => 'content', 'original_id' => '0', 'role_id' => '103'],
        ['id' => '203', 'function_name' => '*', 'module_name' => 'user', 'original_id' => '0', 'role_id' => '102'],
        ['id' => '202', 'function_name' => '*', 'module_name' => 'section', 'original_id' => '0', 'role_id' => '101'],
        ['id' => '201', 'function_name' => '*', 'module_name' => 'content', 'original_id' => '0', 'role_id' => '101'],
    ],
    'ezpolicy_limitation' => [
        ['id' => '504', 'identifier' => 'Language', 'policy_id' => '204'],
        ['id' => '503', 'identifier' => 'Section', 'policy_id' => '204'],
        ['id' => '502', 'identifier' => 'Language', 'policy_id' => '201'],
        ['id' => '501', 'identifier' => 'Section', 'policy_id' => '201'],
    ],
    'ezpolicy_limitation_value' => [
        ['id' => '605', 'limitation_id' => '504', 'value' => 'eng-US'],
        ['id' => '604', 'limitation_id' => '503', 'value' => '2'],
        ['id' => '603', 'limitation_id' => '502', 'value' => 'eng-US'],
        ['id' => '602', 'limitation_id' => '501', 'value' => '1'],
        ['id' => '601', 'limitation_id' => '501', 'value' => '2'],
    ],
    'ezcontentobject' => [
        ['id' => '304'],
        ['id' => '303'],
    ],
];
