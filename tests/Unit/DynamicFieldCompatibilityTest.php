<?php

use App\DTOs\DynamicField;

/*
 * Vito 4.x releases differ in what DynamicField offers (tags() and half() are recent), and a missing method
 * breaks every server page, because Vito builds the forms of all features there. Only methods present since
 * Vito 4.0 may be called directly; newer ones go through a method_exists() guard (see BaseAction::half()).
 */
test('forms call only DynamicField methods available since Vito 4.0', function (): void {
    $allowed = ['make', 'component', 'text', 'password', 'passwordWithToggle', 'textarea', 'select', 'checkbox',
        'alert', 'name', 'label', 'default', 'placeholder', 'description', 'options', 'link', 'className',
        'componentProps', 'toArray'];
    $root = dirname(__DIR__, 2);
    $used = [];
    foreach ([...glob($root.'/Actions/*.php'), ...glob($root.'/Support/*.php')] as $file) {
        // Calls on $field are the guarded ones (method_exists) in BaseAction.
        preg_match_all('/(?<!\$field)->([A-Za-z]+)\(/', (string) file_get_contents($file), $calls);
        $used = [...$used, ...$calls[1]];
    }
    $fieldMethods = array_intersect(array_unique($used), get_class_methods(DynamicField::class));

    expect(array_values(array_diff($fieldMethods, $allowed)))->toBe([]);
});
