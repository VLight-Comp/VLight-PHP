# Utilities

## Sorting

`VLight\Utils\Sorting` holds classic sorting algorithms, each as a class with a static `sort()` method that returns a new sorted array. They're mainly for learning and benchmarking; for everyday code, PHP's `sort()` / `usort()` are faster.

```php
use VLight\Utils\Sorting\QuickSort;
use VLight\Utils\Sorting\MergeSort;

QuickSort::sort([5, 3, 8, 1]);   // [1, 3, 5, 8]
MergeSort::sort([5, 3, 8, 1]);   // [1, 3, 5, 8]
```

| Class | Average time | Notes |
|-------|--------------|-------|
| `BubbleSort`, `BubbleSort2` | O(n²) | `BubbleSort2` stops early when already sorted. |
| `CocktailSort` | O(n²) | Bubble sort in both directions. |
| `GnomeSort` | O(n²) | |
| `InsertionSort` | O(n²) | Fast on nearly sorted data. |
| `SelectionSort` | O(n²) | |
| `OddEvenSort` | O(n²) | |
| `PancakeSort` | O(n²) | |
| `ShellSort` | ~O(n^1.3) | |
| `MergeSort` | O(n log n) | Stable. |
| `QuickSort` | O(n log n) | O(n²) worst case. |
| `HeapSort` | O(n log n) | |
| `TimSort` | O(n log n) | Merge + insertion hybrid. |
| `CountSort` | O(n + k) | Non-negative integers. |
| `RadixSort` | O(nk) | Non-negative integers. |
| `BucketSort` | O(n + k) | Evenly spread numbers. |
| `BeadSort` | O(S) | Positive integers; a curiosity. |

Compare them on your machine:

```bash
php vli benchmark:sort
```

### Sorting records by key

`ArrayKeysSort` sorts a list of arrays or objects by one or more keys:

```php
use VLight\Utils\Sorting\ArrayKeysSort;

$users = [
    ['name' => 'ada',   'age' => 36],
    ['name' => 'Grace', 'age' => 45],
    ['name' => 'alan',  'age' => 36],
];

ArrayKeysSort::sort($users, ['age', 'name']);                          // age, then name (case-insensitive)
ArrayKeysSort::sort($users, ['age'], ArrayKeysSort::ORDER_DESC);
ArrayKeysSort::sort($users, ['name'], ArrayKeysSort::ORDER_ASC, true); // case-sensitive
```

A key missing from an item throws `InvalidArgumentException`.
