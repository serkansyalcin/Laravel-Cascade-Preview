# Filament integration

The optional integration targets Filament 5 actions. Filament is a development dependency for testing and is not required by the core package at runtime. Install `filament/actions:^5.0` in applications using these classes. Filament 3 and 4 are not supported in this increment.

Replace a per-record action with the package subclass:

```php
use CascadePreview\Filament\Actions\DeleteAction;
use CascadePreview\Filament\Actions\ForceDeleteAction;

DeleteAction::make();
ForceDeleteAction::make();
```

Use these in the same record-action or page-header locations as Filament's corresponding actions. Existing labels, authorization configuration, lifecycle hooks, notifications, redirects, and `using()` callbacks remain available. Keep resource policies and action authorization configured as usual; standalone actions must be authorized by your application.

The confirmation modal shows affected tables, related-row counts, and the total including the selected record. Table names are escaped by Blade. Unauthorized actions do not generate counts. Failed or unsupported previews display a generic message, disable the submit action, and stop execution with a notification if submission is attempted. The preview is checked again after the normal `before()` hook, so adding that hook does not replace the package guard.

A normal soft delete does not cascade. Use Filament's built-in `DeleteAction` for soft deletion and this package's `ForceDeleteAction` for a physical-deletion preview. Bulk actions are not supported.

Counts can change between rendering and deletion. The execution check validates that a complete preview is still possible; it does not require unchanged counts or guarantee deletion will succeed. Custom `using()` callbacks and model observers can perform work outside the database cascade report. Do not override the package's `callBefore()` guard or disable confirmation. Replacing modal content hides the report but does not remove the guard.

The package adds a Blade view through the existing service provider. It installs no panel plugin, frontend assets, or migrations. The initial UI copy is English.
