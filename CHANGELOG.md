# Changelog

## main
- feat: `SearchCriteriaBuilder::toRequest()` builds the read request without sending it, so search criteria can be read inside `Query::batch()`, e.g. `Query::batch([SearchCriteriaRepository::query()->mode('searchcriteria')->recordIds([7, 8]), ...])->once()`. In the filter mode the limit and offset are part of the request and only that one page comes back
- chore!: the package requires PHP 8.3 and Laravel 12 or 13. Applications on PHP 8.2 or Laravel 11 stay on the last release that supported them
- feat: `EstateRepository::files($estateId)->stream($fileId)` reads one file without holding it in memory: the returned `OnOfficeFileStream` has the file's `elements` (everything onOffice sends before the content) as soon as they arrive, and `chunks()` yields the decoded content while it is downloaded. A 26 MB file read from the live API peaked at 6 MB of memory. A missing file throws like `find()`, and a query with after-sending callbacks such as `checkUserRecordsRight()` throws, as they would read the whole response
- fix: `where($column, $operator, null)` keeps its operator. A `null` value made the builder read the call as the two-argument form, so `where('Name', '!=', null)` filtered for `Name = '!='`
- feat: `EstateRepository::matchingAddresses($estateData)` finds the addresses whose search criteria match the data of an estate, as the tenant and buyer finder (Immomatching) does (action `get`, resource type `qualifiedsuitors`), e.g. `EstateRepository::matchingAddresses(['vermarktungsart' => 'kauf', 'plz' => '52074'])->get()`. Each record holds the address id, the `percentage` of its best matching search criteria, the id of that `searchcriteria` and the `deviated` fields. The endpoint ignores limits and offsets, so the addresses are read with a single request
- docs: the parameters onOffice added to appointments in 2026 (`mailMessageId`, `recipients`, `confirmedOnly`, `writeProtection`, `useSpecificErrorCodes`, and the sender of `sendConfirmation()`), and selecting and filtering `normalizedPhoneNumbers` on addresses
- feat: `LogBuilder::withChangedFields()` adds the names of the changed fields to each log entry as `fields` (parameter `readChangedValues`, onOffice API release of December 2026), e.g. `LogRepository::query()->withModule('estate')->withChangedFields()->get()`
- docs: what `EstateRepository::files()->modify()` can change, and how onOffice treats the `Titelbild`, link types and `documentAttribute`
- docs: the onOffice API release of November 2026 needs no change to the package. `UserRepository::query()` selects and filters the new `type` (`user`, `apiuser`, `template`) and `online` fields, e.g. `->whereIn('type', ['user', 'apiuser'])`, and the estate `create()` and `modify()` write `multiParkingLot` and `parkingLotTypePriority`. The user list now includes locked users, with their status in `online`
- fix: `AppointmentRepository::files($appointmentId)->get()` reads in pages of 100. onOffice accepts no larger `listlimit` for the files of an appointment and answered the default page size of 500 with `Invalid value for parameter "listlimit"`. `pageSize()` is capped at 100 on this builder
- fix: `fake()` and `preventStrayRequests()` put the repository into the container, as `Http::fake()` does, so they survive `Facade::clearResolvedInstances()`, which Pest's browser plugin runs between requests. Before, the facade then resolved a new repository without the fake or the guard and sent real requests. A repository resolved from the container or injected after `fake()` is now the fake as well
- feat: `UserRepository::list()` reads the ready-made user list (action `get`, resource type `users`): `id`, `username`, `firstname`, `lastname`, `email`, `meetingurl`, `appointmentColor`, `code` and `online` of the users that can be picked in enterprise, without a `select()`. `group($groupId)` limits the list to one group, `onlyOwn()` to the user the credentials belong to. `UserRepository::query()` keeps reading the user records (action `read`, resource type `user`)
- docs: `UserRepository::query()` and `SettingRepository::users()` need a `select()`. Without one onOffice returns no records, so `get()` is empty and `first()` and `find()` are `null`
- perf: `uploadInBlocks()` sends 1 MiB of base64 per request by default instead of 20 KiB. A 2 MB picture takes 3 requests instead of 131, about 1 s instead of 8 s against the live API, and fewer requests leave fewer chances for a block to go missing. onOffice accepted a 30 MB file in a single request
- fix: `save()` and `saveAndLink()` check the size onOffice reports after the last block against the file's size. onOffice appends every block to the temporary file, so a block it received twice or not at all corrupted the file without an error. On a mismatch the upload starts over once from a new temporary file, then throws `IncompleteUploadException` (an `OnOfficeException`), so a corrupt file is never linked. Responses without a `filesize`, as most fakes return, skip the check; `FileUploadFactory::filesize()` sets one
- feat: `AddressRepository::hierarchyContacts($addressId)` reads the addresses to contact within the contact hierarchy of a parent address (action `get`, resource type `addressHierarchyContacts`). Which addresses come back depends on the parent's `receiverSelection`
- feat: `ActivityBuilder::estateIds()` reads the activities of several estates in one request, e.g. `ActivityRepository::query()->estateIds([2507, 2508])->get()`. Creating an activity still takes a single `estateId()`

## v2.6.0
- feat: `ON_OFFICE_BASE_URL` sets `onoffice.base_url`, so an application can send its requests to another API version or through a proxy without publishing the config

## v2.5.0
- fix: a batch sent after a query with `timeout()` (v2.4.0) or `retry()` used that query's timeout and retry count instead of the configured ones
- feat: `retry(int $times)` on any query overrides `onoffice.retry.count` for that query only, e.g. `SettingRepository::regions()->timeout(90)->retry(1)->get()` to try a slow call once instead of three times

## v2.4.0
- feat: configurable HTTP timeout. `onoffice.timeout` (default 30 seconds, as before) sets how long to wait for the onOffice API; `timeout(int $seconds)` on any query overrides it for that query only, e.g. `SettingRepository::regions()->timeout(120)->get()`

## v2.3.0
- feat: add `SearchCriteriaRepository::matching()` to find the search criteria that match a set of field values (action `get`, resource type `search`, resource id `searchcriteria`), with `searchData()`, `select()`/`outputAll()`, `groupByAddress()`, `orderBy()`, `count()` and `paginate()`; the endpoint pages with `offset`/`limit` and cannot order by `Id`
- feat: add `SearchCriteriaBuilder::modify()` to change a search criteria's fields (`addModify(...)->modify($id)`)
- feat: add `SearchCriteriaBuilder::delete()` to delete a search criteria
- feat: `SearchCriteriaRepository::query()->mode('filter')` lists search criteria without ids, filtered and sorted by their `_meta` fields (`where()`, `orderBy()` (required), `offset()`, `limit()`, `first()`); pages are read until one comes back short because the endpoint reports the page size as `cntabsolute`
- fix: `SearchCriteriaBuilder::create()` sends custom parameters set via `parameter()`

## v2.2.0
- feat: add `SearchCriteriaRepository::fields()` to read the fields configured as search criteria, grouped by category (resource type `searchCriteriaFields`); pass `language` / `additionalTranslations` via `parameter()`
- fix: `SettingRepository::regions()` crashed with `Unknown named parameter` as soon as a custom parameter such as `language` was set; custom parameters are now sent as request parameters

## v2.1.0
- perf: the HTTP connection to the onOffice API is reused across requests within a process. Every request after the first skips the TCP and TLS handshake (about 130ms per call). One Guzzle handler is bound as a container singleton under `OnOfficeService::HTTP_HANDLER`; set `onoffice.reuse_connection` to `false` to restore a fresh connection per request
- feat: read-only mode refuses every mutating action (`create`, `modify`, `delete`, `do`) before it is sent and throws a `ReadOnlyViolationException` — switch it on globally (`ON_OFFICE_READ_ONLY` / `onoffice.read_only`), per credentials (`new OnOfficeApiCredentials(..., readOnly: true)`, `withCredentials($token, $secret, readOnly: true)`) or per query (`->readOnly()`); each layer only ever turns it on, and it guards the package's own code paths, not the token itself

## v2.0.0
- See [UPGRADE.md](UPGRADE.md) for the breaking changes below.
- feat: add `EstateRepository::languages()` to read an estate's language variants (`EstateRepository::languages(31)->get()`)
- fix: `AddressBuilder`/`ActivityBuilder` reads and `EstateBuilder`/`AddressBuilder` search() encoded `orderBy()` incorrectly, silently dropping the requested sort direction (or sorting on garbage); all builders now share one `sortby` encoding
- breaking: a failing page anywhere in a paginated read (`get()`, `each()`, `chunked()`) now throws the `OnOfficeException` instead of logging it and returning the pages collected so far; faked repositories already behaved this way
- breaking: the deprecated `ActivityBuilder` methods `estate()`, `address()`, `recordIdsAsEstate()`, `recordIdsAsAddress()` and `recordIds()` are removed — use `estateId()` and `addressIds()`

## v1.20.0

- feat: batches can carry credentials — a builder's `withCredentials()` applies to the whole batch, and `Query::batch([...])->withCredentials(...)` credentials raw `OnOfficeRequest` objects; builders with conflicting credentials in one batch throw
- feat: `withId()` reads send exactly the request `find()` sends (no `listlimit`/`listoffset`), and `find()` accepts string ids to match `withId()`
- fix: a batch response must contain exactly one result per action — a short or long response throws instead of silently misaligning results
- fix: a batch containing a builder from a faked or stray-preventing repository throws a `StrayRequestException` instead of silently hitting the live API; batches are faked through `Query::fake()` only
- fix: `TaskRepository::query()->withId($id)->count()` counts the targeted record instead of all tasks
- fix: a failing top-level status on a non-first faked batch page throws instead of being silently dropped — fail a single action with `errorCodeResult`/`messageResult`
- breaking: `OnOfficeRequest::toActionArray()` now requires the `OnOfficeService` it is signed with; `toRequestArray()` is unchanged
- breaking: `ImprintBuilder::find()` removed — the impressum is a singleton record whose id the API ignores; use `first()`

## v1.17.0

- feat: add `SearchCriteriaBuilder::get()` to read multiple search criteria by id in a single request (`recordIds([...])->get()`); `find()` still returns only the first record

## v1.8.2

- chore: allow laravel 12

## v1.8.1

- chore: allow withCredentials with DTO

## v1.8.0

- feat: add LogRepository

## v1.7.0
- feat: add handy where helpers (whereNot, whereIn, whereNotIn, whereBetween, whereLike, whereNotLike)

## v1.6.0
- feat: add efficient count() to ActivityRepository, AddressRepository, EstateRepository, and SettingsRepository::user()

## v1.5.10
- allow passing strings to relation trait so new relations do not have to be added every time they are used
- add missing relation type to trait

## v1.5.9
- add string type to base factory id() method
 
## v1.5.8
- fix incorrect exception type on invalid create query

## v1.5.7
- enable create call in searchcriteria repository

## v1.5.6
- enable filtering in address and estate search api calls

## v1.5.5
- adds MacroRepository to resolve macros

## v1.5.4
- enable setting both estateId and addressIds on activity repository
- deprecates the current way of setting ids on activity repository

## v1.5.3
- enable search request on estate repository

## v1.5.2
- fixes user repository find function

## v1.5.1
- fixes issue where requests with strings as resource types could not be processed when generating the hmac

## v1.5.0
- feat: enable withCredentials call on Builder so config is not needed to set runtime credentials

## v1.4.4
- fix type annotation for upload function on file repository

## v1.4.3
- Enable passing strings for ResourceTypes in the OnOfficeRequestDTO so users are not constrained by the enum

## v1.4.2
- Add EstatePictures call

## v1.4.1
- Prefer response error messages over general messages when available

## v1.4.0
- Refactored the passing of the request to the on office service
- Added a method to get the last request response pair from the repository
- Added die and dump functions to the queries
- Fixed ImprintBuilder cannot return imprint with find
- Added a file to collect default fields which exist in most clients (currently only added estate info)
- Added a helper to easily clean empty fields from onOffice responses (`clean_elements`)
- Fix return type for find actions, as they might be null if find does not resolve the record

## v1.3.0
- Added a throw to stub responses

## v1.2.7
- Added a query exception to filter repository
- Added more relation types

## v1.2.6
- Added Get Filters Repository

## v1.2.5
- Fixed retry option does not handle timestamp change

## v1.2.4
- Add more address-estate relation types

## v1.2.3
- Increased default file upload block size to more performant value

## v1.2.2
- Fixed the missing overwrite of the list limit

## v1.2.1
- Added a resource type multiselectkey
- Added the body const modul

## v1.2.0
- Added a sequence method for base repository to repeat a response

## v1.1.3
- Fixes first() method on Estate- and ImprintRepository
- Adds credential validation on `HMAC Invalid` exceptions for easier debugging

## v1.1.2
- Allows integer values for elements function in factories

## v1.1.1
- Added tipster for relation type enum

## v1.1.0
- Fix on office request for field first

## v1.0.0
- Overhaul of the package to use a new fake implementation
- Overhaul of the package to remove the fake builder classes
- Added the ability to call a custom request

## v0.13.6
- Fixed typo on relation create

## v0.13.5
- Fixed estate find method

## v0.13.4
- Added a take method to limit the number of records returned

## v0.13.3
- Changed the search implementation to use the full page size

## v0.13.2
- Added a search implementation to the address repository

## v0.13.1
- Added real support of fake relation repository

## v0.13.0
- Added a exception fake implementation
- Added relation create to relation builder

## v0.12.4
- Added estate create fake method to estate repository

## v0.12.3
- Fix estate create should return array

## v0.12.2
- Added estate create to estate builder

## v0.12.1
- Added nullable faker factory

## v0.12.0
- Added nullable first method

## v0.11.0
- Fixed the upload builder fake implementation to match the real implementation

## v0.10.3
- Added previously added upload in chunks method to fake builder

## v0.10.2
- Added a upload in chunks method to the file repository

## v0.10.1
- Fixed the action for find address

## v0.10.0
- Added error code to on office exception
- Added a method to get the error from the on office exception
- Added a stringify method to an office error
- Added a handling for response errors in the status key

## v0.9.1
- Added the api claim back to the request factory

## v0.9.0
- Added direct config access for onOffice credentials

## v0.8.5
- Added action query to settings repository

## v0.8.4
- Added a fallback to empty responses on first and find in fake context

## v0.8.3
- Added search criteria factory

## v0.8.2
- Added search criteria repository

## v0.8.1
- Added a field repository fake

## v.0.8.0
- Added the parameter helper to all repositories

## v0.7.7
- Fixed typo of addressids

## v0.7.6
- Added address creation to the address repository

## v0.7.5
- Added the activity log repository

## v0.7.4
- Added imprint to the settings repository

## v0.7.3
- Added an exception when the file is not found in a estate file query
- Added a modify method for estate files

## v0.7.2
- Fixed a typo where the delete method of estate files returns an error

## v0.7.1
- Added delete to estate file repository

## v0.7.0
- Added upload file Repository

## v0.6.0
- Fixed a bug where the extended claim is not set in the request factory

## v0.5.4
- Fixed a bug where the filters are not wrapped in an array for each column

## v0.5.3
- The return types of the builder methods are now static instead of self

## v0.5.2
- The request all method will now check the response for extract ability of the response

## v0.5.1
- Added missing address fake builder country iso code type setter

## v0.5.0
- Added missing address query fake method
- Added modify method to base builder

## v0.4.1
- Added missing estate files fake method

## v0.4.0
- Moved user repository query to settings repository
- Added regions to settings repository
- Added non-filterable, non-limitable, non-sortable and non-selectable traits to repositories if needed

## v0.3.0
- Added a fake implementation for the estate repository
- Added a fake implementation for the marketplace repository
- Added a fake implementation for the user repository
- Added a ResponseFactory for testing

## v0.2.3
- Added a user repository
- Added a marketplace repository
- Removed the readonly state from repositories, to allow mocking

## v0.2.2
- Added a fallback for on office config values

## v0.2.1
- Changed code style

## v0.2.0
- Added chunked method to repositories
- Added estate files builder
- Added relation repository
- Added recordIds to address builder

## v0.1.0
- Initial release
