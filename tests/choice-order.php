<?php
require dirname(__DIR__) . '/src/helpers.php';
$choices = ['type' => 'select', 'options' => ['Zebra', 'apple', 'Program 10', 'Program 2']];
$before = $choices;
if (array_column(field_choices($choices), 'label') !== ['apple', 'Program 2', 'Program 10', 'Zebra'] || $before !== $choices) { throw new RuntimeException('Alphabetic display ordering changed source choices or sorted incorrectly'); }
$terms = ['listId' => 'another_terms_list', 'choiceOrder' => 'startOn', 'optionDetails' => [
    ['code' => 'FALL', 'label' => 'Fall 2027', 'startOn' => '2027-08-01', 'description' => 'Fall help'],
    ['code' => 'UNKNOWN', 'label' => 'Undated', 'description' => ''],
    ['code' => 'SPRING', 'label' => 'Spring 2027', 'startOn' => '2027-01-01', 'description' => 'Spring help'],
]];
$before = $terms;
$sorted = field_choices($terms);
if (array_column($sorted, 'code') !== ['SPRING', 'FALL', 'UNKNOWN'] || $sorted[0]['description'] !== 'Spring help' || $before !== $terms) { throw new RuntimeException('Term ordering or snapshot preservation failed'); }
echo "Choice display ordering passed: alphabetic labels, natural numbers, term dates, undated fallback, stable codes/help, and unchanged source snapshots.\n";
