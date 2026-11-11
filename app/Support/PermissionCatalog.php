<?php

namespace App\Support;

final class PermissionCatalog
{
    public const PEOPLE_EDIT = 'people.edit';

    public const PEOPLE_DELETE = 'people.delete';

    public const PEOPLE_MERGE = 'people.merge';

    public const CHURCHES_VIEW = 'churches.view';

    public const CHURCHES_EDIT = 'churches.edit';

    public const CHURCHES_DELETE = 'churches.delete';

    public const EVENTS_VIEW = 'events.view';

    public const EVENTS_EDIT = 'events.edit';

    public const EVENTS_DELETE = 'events.delete';

    public const EVENT_ATTENDANCE_EDIT = 'event_attendance.edit';

    public const DATA_EXPORT = 'data.export';

    public const DATA_QUALITY_VIEW = 'data_quality.view';

    public const DATA_QUALITY_REVIEW = 'data_quality.review';

    public const TAGS_MANAGE = 'tags.manage';

    public const ACTIVITY_TYPES_MANAGE = 'activity_types.manage';

    public const USERS_MANAGE = 'users.manage';

    public const SHARED_VIEWS_PUBLISH = 'shared_views.publish';

    public const NOTES_MANAGE_ALL = 'notes.manage_all';

    public const ACTIVITIES_MANAGE_ALL = 'activities.manage_all';

    public const GENERAL_SETTINGS_MANAGE = 'general_settings.manage';

    public const IMPORTS_MANAGE = 'imports.manage';

    public const INTEGRATION_CREDENTIALS_MANAGE = 'integration_credentials.manage';

    public const BROADCASTS_SEND = 'broadcasts.send';

    public const BROADCASTS_VIEW_ALL = 'broadcasts.view_all';

    public static function definitions(): array
    {
        return [
            'People' => [
                self::PEOPLE_EDIT => ['Edit people', 'Create people and edit shared details for people the user can see.'],
                self::PEOPLE_DELETE => ['Delete people', 'Delete visible people when the user can edit every attached segment.'],
                self::PEOPLE_MERGE => ['Merge people', 'Merge duplicate people across every attached segment.'],
                self::NOTES_MANAGE_ALL => ['Manage all notes', 'Edit or delete notes created by other users.'],
                self::ACTIVITIES_MANAGE_ALL => ['Manage all activities', 'Edit or delete activities created by other users.'],
            ],
            'Churches' => [
                self::CHURCHES_VIEW => ['View churches', 'Browse church records and contact information.'],
                self::CHURCHES_EDIT => ['Edit churches', 'Create and update churches without deleting them.'],
                self::CHURCHES_DELETE => ['Delete churches', 'Permanently delete unused church records.'],
            ],
            'Events' => [
                self::EVENTS_VIEW => ['View events', 'Browse event definitions, occurrences, and attendance totals.'],
                self::EVENTS_EDIT => ['Edit events', 'Create and update event definitions and occurrences.'],
                self::EVENTS_DELETE => ['Delete events', 'Delete unused event definitions and occurrences.'],
                self::EVENT_ATTENDANCE_EDIT => ['Manage attendance', 'Add, update, and remove event attendance.'],
            ],
            'Data' => [
                self::DATA_EXPORT => ['Export data', 'Export records and copy bulk email lists.'],
                self::DATA_QUALITY_VIEW => ['View data quality', 'View data-quality reports and review queues.'],
                self::DATA_QUALITY_REVIEW => ['Review data quality', 'Complete data-quality review actions, excluding merges.'],
                self::SHARED_VIEWS_PUBLISH => ['Publish shared views', 'Create and update views visible to other users.'],
            ],
            'Communications' => [
                self::BROADCASTS_SEND => ['Send email broadcasts', 'Manage email templates, and compose, test, and send bulk email to people the user can see.'],
                self::BROADCASTS_VIEW_ALL => ['View all broadcasts', 'View email broadcasts and their recipients created by other users.'],
            ],
            'Configuration' => [
                self::TAGS_MANAGE => ['Manage tags', 'Create and maintain tags for editable segments.'],
                self::ACTIVITY_TYPES_MANAGE => ['Manage activity types', 'Create and maintain activity types.'],
            ],
            'Administration' => [
                self::USERS_MANAGE => ['Manage users', 'Invite and maintain users within the manager\'s authority.'],
                self::GENERAL_SETTINGS_MANAGE => ['Manage general settings', 'Change system-wide application settings.'],
                self::IMPORTS_MANAGE => ['Manage imports', 'Review and execute all data imports.'],
                self::INTEGRATION_CREDENTIALS_MANAGE => ['Manage integration credentials', 'Issue credentials for external integrations.'],
            ],
        ];
    }

    public static function all(): array
    {
        return collect(self::definitions())->flatMap(fn (array $permissions) => array_keys($permissions))->values()->all();
    }

    public static function roles(): array
    {
        return [
            'user' => [
                'label' => 'Standard User',
                'description' => 'Baseline access to view churches and events. Segment access is assigned separately.',
                'permissions' => [self::CHURCHES_VIEW, self::EVENTS_VIEW],
            ],
            'people_editor' => [
                'label' => 'People Editor',
                'description' => 'Edits shared details for visible people. Does not delete or merge people.',
                'permissions' => [self::PEOPLE_EDIT],
            ],
            'church_editor' => [
                'label' => 'Church Editor',
                'description' => 'Creates and edits churches without deleting them.',
                'permissions' => [self::CHURCHES_VIEW, self::CHURCHES_EDIT],
            ],
            'event_manager' => [
                'label' => 'Event Manager',
                'description' => 'Manages event definitions, occurrences, and attendance.',
                'permissions' => [self::EVENTS_VIEW, self::EVENTS_EDIT, self::EVENTS_DELETE, self::EVENT_ATTENDANCE_EDIT],
            ],
            'data_quality_reviewer' => [
                'label' => 'Data Quality Reviewer',
                'description' => 'Reviews data-quality queues without merging or deleting records.',
                'permissions' => [self::DATA_QUALITY_VIEW, self::DATA_QUALITY_REVIEW],
            ],
            'data_steward' => [
                'label' => 'Data Steward',
                'description' => 'Performs restricted destructive cleanup, merges, and exports.',
                'permissions' => [self::PEOPLE_EDIT, self::PEOPLE_DELETE, self::PEOPLE_MERGE, self::CHURCHES_VIEW, self::CHURCHES_EDIT, self::CHURCHES_DELETE, self::DATA_EXPORT, self::DATA_QUALITY_VIEW, self::DATA_QUALITY_REVIEW],
            ],
            'user_manager' => [
                'label' => 'User Manager',
                'description' => 'Invites and maintains non-administrator users within their own authority.',
                'permissions' => [self::USERS_MANAGE],
            ],
            'configuration_manager' => [
                'label' => 'Configuration Manager',
                'description' => 'Maintains tags and activity types.',
                'permissions' => [self::TAGS_MANAGE, self::ACTIVITY_TYPES_MANAGE],
            ],
            'broadcaster' => [
                'label' => 'Email Broadcaster',
                'description' => 'Sends bulk email broadcasts to people the user can see.',
                'permissions' => [self::BROADCASTS_SEND],
            ],
            'recruiter' => [
                'label' => 'Recruiter',
                'description' => 'Makes the user available for recruiter assignment. Recruiting access is assigned separately.',
                'permissions' => [],
            ],
            'system_admin' => [
                'label' => 'System Administrator',
                'description' => 'Full system control, including imports, integrations, and every segment.',
                'permissions' => self::all(),
            ],
        ];
    }

    public static function role(string $role): array
    {
        return self::roles()[$role] ?? [
            'label' => str($role)->headline()->toString(),
            'description' => '',
            'permissions' => [],
        ];
    }
}
