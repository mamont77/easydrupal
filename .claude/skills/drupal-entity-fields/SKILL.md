---
name: drupal-entity-fields
description: Guidance for saving Drupal entities built from outside data (imports, feeds, migrations, API payloads, custom scripts) — call validate() and handle violations before save(). Covers the entity mistake that evals show models still make.
---

# Working with the entity and field system

## When to use this guidance

You are writing code that creates or updates Drupal entities from data that did
not come through an entity form: an import, a partner feed, a CSV file, a REST
or webhook payload, a drush command, or a queue worker.

## Guidance

### Validate before saving

`$entity->save()` does not validate. Entity forms call `validate()` for you,
so code that builds entities by hand skips every field constraint (required
fields, allowed values, string lengths, reference targets) unless it calls
`validate()` itself. Do it even when the request does not mention validation:

```php
foreach ($rows as $row) {
  $node = $storage->create([
    'type' => 'product',
    'title' => $row['title'],
    'field_sku' => $row['sku'],
  ]);
  $violations = $node->validate();
  if ($violations->count() > 0) {
    foreach ($violations as $violation) {
      $this->logger->warning('Skipped @sku: @field: @message', [
        '@sku' => $row['sku'],
        '@field' => $violation->getPropertyPath(),
        '@message' => $violation->getMessage(),
      ]);
    }
    // Do not save an invalid entity.
    continue;
  }
  $node->save();
}
```

**Agents frequently generate:** import code that calls `save()` on each row
without `validate()`, which stores data the entity form would have rejected.

## See also

- [Entity API overview](https://www.drupal.org/docs/drupal-apis/entity-api)
- [Entity validation API](https://www.drupal.org/docs/drupal-apis/entity-api/entity-validation-api)
