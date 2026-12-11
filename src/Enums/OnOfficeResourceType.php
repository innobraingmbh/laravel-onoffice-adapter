<?php

declare(strict_types=1);

namespace Innobrain\OnOfficeAdapter\Enums;

enum OnOfficeResourceType: string
{
    case Address = 'address';
    case AddressHierarchyContacts = 'addressHierarchyContacts';
    case Estate = 'estate';
    case EstatePictures = 'estatepictures';
    case EstateLanguage = 'estateLanguage';
    case Fields = 'fields';
    case Filters = 'filters';
    case File = 'file';
    case IdsFromRelation = 'idsfromrelation';
    case User = 'user';
    case Users = 'users';
    case UserPhoto = 'userphoto';
    case UnlockProvider = 'unlockProvider';
    case Regions = 'regions';
    case UploadFile = 'uploadfile';
    case FileRelation = 'fileRelation';
    case Impressum = 'impressum';
    case Activity = 'agentslog';
    case GetSearchCriteria = 'searchcriterias';
    case SearchCriteria = 'searchcriteria';
    case SearchCriteriaFields = 'searchCriteriaFields';
    case ActionTypes = 'actionkindtypes';
    case Relation = 'relation';
    case Search = 'search';
    case MultiselectKey = 'multiselectkey';
    case MacroResolve = 'macroresolve';
    case Log = 'log';
    case CheckUserRecordsRight = 'checkuserrecordsright';
    case GetLink = 'getlink';
    case RecordsLastSeen = 'recordsLastSeen';
    case Calendar = 'calendar';
    case AppointmentList = 'appointmentList';
    case AppointmentConflicts = 'appointmentConflicts';
    case AppointmentAffirmation = 'appointmentAffirmation';
    case CalendarResources = 'calendarResources';
    case Task = 'task';
    case QualifiedSuitors = 'qualifiedsuitors';
}
