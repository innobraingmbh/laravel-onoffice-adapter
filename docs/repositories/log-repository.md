# Log Repository

Read API log entries.

## Usage

```php
use Innobrain\OnOfficeAdapter\Facades\LogRepository;

$logs = LogRepository::query()->get();
$log = LogRepository::query()->limit(1)->first();

$logs = LogRepository::query()
    ->withModule('estate')
    ->withAction('create')
    ->withUserId(5)
    ->withChangedFields()
    ->get();

$count = LogRepository::query()->withModule('estate')->limit(0)->count();

LogRepository::query()->each(fn ($logs) => /* process */);
```

::: warning
Log reads require an admin API user. Other users get an access violation (error 156).

The API requires a `listlimit` between 0 and 500, and `cntabsolute` echoes the number of returned rows instead of reporting a true total. `get()` and `each()` set the limit automatically; `first()` needs an explicit `limit(1)`. `count()` only returns the real total with `limit(0)`. Any other limit makes it return that limit. `find($id)` sends no `listlimit` and is rejected by the API. Filter with `get()` instead.
:::

## Response

Each record has the shape `{id, type, elements}`:

| Field | Description |
|-------|-------------|
| `id` | Log entry ID |
| `type` | Always `Log` |
| `elements.module` | Module name |
| `elements.action` | Action performed |
| `elements.userId` | User ID, or `null` |
| `elements.dateTime` | When the action occurred |
| `elements.resourceId` | ID of the affected record |
| `elements.resourceTable` / `elements.resourcePk` | Affected table and primary key |
| `elements.fields` | Names of the changed fields, only with `withChangedFields()` |

## Changed Fields

`withChangedFields()` adds the names of the fields each entry logged, without their old or new values:

```php
$logs = LogRepository::query()
    ->withModule('estate')
    ->withAction('edit')
    ->withChangedFields()
    ->get();
```

```php
['id' => 140695, 'type' => 'Log', 'elements' => ['id' => '140695', 'action' => 'edit', 'module' => 'estate', 'userId' => '29', 'dateTime' => '2026-12-02 10:14:39', 'resourceId' => '5837', 'resourceTable' => null, 'resourcePk' => null, 'fields' => ['status2']]]
```

One modify can produce several entries: archiving an estate logged `['status']`, `['status2']` and `['modified', 'geaendert_am']` separately. An entry that logged no fields has an empty array. The log cannot be filtered by field name.
