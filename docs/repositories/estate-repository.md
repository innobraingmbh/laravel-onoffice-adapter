# Estate Repository

Manage real estate data from onOffice. The resource type is `estate`.

## Querying Estates

```php
use Innobrain\OnOfficeAdapter\Facades\EstateRepository;

$estates = EstateRepository::query()->get();
$estate = EstateRepository::query()->first();
$estate = EstateRepository::query()->find(100);
```

## Selecting Fields

```php
$estates = EstateRepository::query()
    ->select(['Id', 'kaufpreis', 'objekttitel'])
    ->addSelect('wohnflaeche')
    ->get();
```

## Filtering

Operators: `=`, `>`, `<`, `>=`, `<=`, `!=`, `<>`, `between`, `like`, `not like`, `in`, `not in`.

```php
$estates = EstateRepository::query()
    ->where('status', 1)
    ->where('kaufpreis', '<', 300000)
    ->whereIn('objektart', ['haus', 'wohnung'])
    ->whereNotIn('objekttyp', ['buero'])
    ->whereNot('reserviert', 1)
    ->whereBetween('wohnflaeche', 50, 150)
    ->whereLike('objekttitel', '%Villa%')
    ->whereNotLike('objekttitel', '%Garage%')
    ->get();
```

## Conditional Queries

```php
$estates = EstateRepository::query()
    ->when($minPrice, fn ($q) => $q->where('kaufpreis', '>=', $minPrice))
    ->get();
```

## Sorting & Pagination

```php
$estates = EstateRepository::query()
    ->orderBy('kaufpreis')
    ->orderByDesc('geaendert_am')
    ->offset(100)
    ->limit(50)
    ->pageSize(100) // Records per API call (max 500)
    ->get();
```

## Search

Search by estate address, owner, or external estate number:

```php
$estates = EstateRepository::query()
    ->setInput('Karmelitenstr.')
    ->search();
```

## Create & Modify

```php
$estate = EstateRepository::query()
    ->create([
        'objektart' => 'haus',
        'nutzungsart' => 'wohnen',
        'vermarktungsart' => 'kauf',
        'kaufpreis' => 200000,
    ]);

EstateRepository::query()
    ->addModify(['kaufpreis' => 180000, 'status2' => 'status2obj_aktiv'])
    ->modify(100);
```

### Parking Lots

`multiParkingLot` writes the count, price and marketing type per parking lot type, on create and on modify. `parkingLotTypePriority` sets the type transmitted to ImmobilienScout24.

```php
EstateRepository::query()
    ->addModify([
        'multiParkingLot' => [
            'garage' => ['Count' => 1, 'Price' => 25000, 'MarketingType' => 'buy'],
            'undergroundGarage' => ['Count' => 2, 'Price' => 120, 'MarketingType' => 'rent'],
        ],
        'parkingLotTypePriority' => 'garage',
    ])
    ->modify(100);
```

The types are `carport`, `duplex`, `parkingSpace`, `garage`, `multiStoryGarage`, `undergroundGarage` and `otherParkingLot`. `MarketingType` is `buy`, `rent` or `null`, and every type you pass needs all three of `Count`, `Price` and `MarketingType`.

A modify replaces the types you pass and leaves the others as they are. To clear a type, pass `['Count' => 0, 'Price' => 0, 'MarketingType' => null]`.

Selecting `multiParkingLot` reads all seven types back, with every value as a string: `['Count' => '2', 'Price' => '120.50', 'MarketingType' => 'rent']`. A cleared type reads as `'0'`, `'0.00'` and `''`.

`parkingLotTypePriority` takes one of the types or `gesamt`, an empty string resets it. It is write-only: selecting it fails with "Unknown field: parkingLotTypePriority".

::: warning
`status` cannot be written: an integer is rejected as a type error, a string returns success without being applied, and on create it is silently ignored. Write `status2` instead (`status2obj_aktiv`, `status2obj_archiviert`). It cascades into `status`.
:::

::: warning
Modifying `benutzer` (Betreuer) only works while the record still belongs to the API user, and the value is never validated. A nonexistent ID is stored. Once `benutzer` is anyone else, every further `benutzer` modify returns success and changes nothing.
:::

## Estate Files

```php
$files = EstateRepository::files(100)->get();
$file = EstateRepository::files(100)->find(12);

EstateRepository::files(100)
    ->addModify('Art', 'Titelbild')
    ->modify(12);

EstateRepository::files(100)->delete(12);
```

`modify()` changes `title`, `freetext`, `Art` and `documentAttribute`:

```php
EstateRepository::files(100)
    ->addModify(['title' => 'Living room', 'freetext' => 'South side'])
    ->modify(12);
```

- An estate has one `Titelbild`. Making another file the `Titelbild` turns the previous one into a `Foto`.
- `Art` cannot change between a link type (`Link`, `Film-Link`, `Ogulo-Link`, `Objekt-Link`) and a file type. onOffice rejects it, like an unknown `Art`, with "Invalid file type".
- `documentAttribute` takes the key of a document attribute configured in enterprise. Any other value fails with "Invalid singleselect key".

Uploading, modifying and deleting a file each update the estate's `geaendert_am`.

`stream()` reads one file without holding it in memory. Its `elements` hold everything onOffice sends before the content (`type`, `filename`, `originalname`, `fileSize`, `ispublishedonhomepage`, …), and `chunks()` yields the decoded content while it is downloaded, so a response can start before the file has arrived:

```php
$file = EstateRepository::files(100)
    ->parameters(['showispublishedonhomepage' => true])
    ->stream(12);

return response()->stream(function () use ($file) {
    foreach ($file->chunks() as $chunk) {
        echo $chunk;
    }
}, 200, ['Content-Type' => 'application/pdf']);
```

A missing file throws `OnOfficeException` with `File_Not_Found`, as `find()` does. The content can be read once, and an error in it (cut off or not base64) throws while `chunks()` is read. A query with after-sending callbacks, such as `checkUserRecordsRight()`, throws a `LogicException`, because they would read the whole response.

## Estate Pictures

```php
$pictures = EstateRepository::pictures(100)->get();
$pictures = EstateRepository::pictures([100, 101])->get();

$pictures = EstateRepository::pictures(100)
    ->category(['Titelbild', 'Foto'])
    ->size(800, 600)
    ->language('en')
    ->get();

EstateRepository::pictures([100, 101])->each(function (array $pictures) {
    // Process chunk
});
```

Categories: `Titelbild`, `Foto`, `Foto_gross`, `Grundriss`, `Lageplan`, `Epass_Skala`, `Panorama`, `Link`, `Film-Link`, `Ogulo-Link`, `Objekt-Link`, `Expose`

Customers can define their own categories. The API cannot enumerate them, so custom names must be known up front.

## Estate Languages

Read the language variants of a multilingual estate (multi-language module). The resource type is `estateLanguage`.

```php
$languages = EstateRepository::languages(100)->get();
$language = EstateRepository::languages(100)->first();
```

Each variant is its own estate record: `id` is the variant's estate id, `language` is a 3-letter ISO code, and `mainLangId` points to the main variant's id.

```php
[
    ['id' => 100, 'type' => 'estateLanguage', 'elements' => ['language' => 'DEU', 'isMain' => true, 'mainLangId' => 100]],
    ['id' => 101, 'type' => 'estateLanguage', 'elements' => ['language' => 'ENG', 'isMain' => false, 'mainLangId' => 100]],
]
```

`get()` reads all variants in a single request. There is no pagination and no `each()`. To read the variants of many estates in one API call, batch the builders with [`Query::batch()`](./query-repository.md):

```php
use Innobrain\OnOfficeAdapter\Facades\Query;

$results = Query::batch([
    EstateRepository::languages(100),
    EstateRepository::languages(200),
])->once();
```

To read the translated field contents of a specific variant, query the estate with the `estatelanguage` parameter (see [Custom Parameters](#custom-parameters) below).

## Matching Addresses

Find the addresses whose search criteria match the data of an estate, as the tenant and buyer finder (Immomatching) in enterprise does. The resource type is `qualifiedsuitors`.

```php
$addresses = EstateRepository::matchingAddresses(['vermarktungsart' => 'kauf', 'objektart' => 'haus', 'plz' => '52074'])->get();
$address = EstateRepository::matchingAddresses(['vermarktungsart' => 'kauf'])->first();
```

The keys are estate field names. The estate does not have to exist, so a listing can be matched before it is saved. Each record's `id` is the address id. `percentage` is the hit rate of the address's best matching search criteria, `searchcriteria` is the id of that search criteria and `deviated` lists the fields that deviate from it.

```php
[
    ['id' => 191, 'type' => '', 'elements' => ['percentage' => 100, 'deviated' => [[]], 'searchcriteria' => 521]],
    ['id' => 205, 'type' => '', 'elements' => ['percentage' => 50, 'deviated' => [['strasse' => 0]], 'searchcriteria' => 517]],
]
```

`get()` reads all matching addresses in a single request. The endpoint ignores limits and offsets, so there is no pagination and no `each()`. To match the addresses of many estates in one API call, batch the builders with [`Query::batch()`](./query-repository.md):

```php
use Innobrain\OnOfficeAdapter\Facades\Query;

$results = Query::batch([
    EstateRepository::matchingAddresses(['vermarktungsart' => 'kauf']),
    EstateRepository::matchingAddresses(['vermarktungsart' => 'miete']),
])->once();
```

To read the search criteria themselves instead of the addresses, use [`SearchCriteriaRepository::matching()`](./search-criteria-repository.md#matching).

## Custom Parameters

```php
$estates = EstateRepository::query()
    ->parameters([
        'georangesearch' => ['country' => 'DEU', 'zip' => '52068', 'radius' => 10],
    ])
    ->get();

$estates = EstateRepository::query()
    ->parameters(['estatelanguage' => 'ENG', 'filterid' => 109])
    ->get();
```

## Counting & Chunked Processing

```php
$count = EstateRepository::query()->where('status', 1)->count();

EstateRepository::query()
    ->where('status', 1)
    ->each(function (array $estates) {
        // Process chunk
    });
```

## Debugging

```php
EstateRepository::query()->dump()->get();  // Dump request
EstateRepository::query()->dd()->get();    // Dump and die
EstateRepository::query()->raw()->get();   // Dump raw array
```

## Middleware

```php
EstateRepository::query()
    ->before(fn ($request) => Log::info('Sending', ['r' => $request]))
    ->after(fn ($response) => Log::info('Received', ['s' => $response->status()]))
    ->get();
```

## Alternative Credentials

```php
$estates = EstateRepository::query()
    ->withCredentials($token, $secret, $apiClaim)
    ->get();
```

## Common Field Names

| Field | Description |
|-------|-------------|
| `status` | 1 = Active, 2 = Pending, 0 = Archive. Read-only; write `status2` |
| `status2` | `status2obj_aktiv` / `status2obj_archiviert`. The writable status |
| `objektart` | Property type (haus, wohnung, grundstueck) |
| `nutzungsart` | Type of use (wohnen, gewerbe) |
| `vermarktungsart` | Marketing type (kauf, miete) |
| `kaufpreis` | Purchase price |
| `kaltmiete` / `warmmiete` | Cold/warm rent |
| `wohnflaeche` | Living area |
| `grundstuecksflaeche` | Plot area |
| `anzahl_zimmer` | Number of rooms |
| `verkauft` | Sold/rented (1 = yes) |
| `reserviert` | Reserved (1 = yes) |
| `geaendert_am` | Last modified date |

See also: [File Repository](./file-repository.md)
