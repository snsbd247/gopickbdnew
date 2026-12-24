<?php

namespace App\Filament\Resources\AttendanceDeviceResource\Pages;

use App\Filament\Resources\AttendanceDeviceResource;
use App\Filament\Support\NrListPage;
use App\Models\AttendanceDevice;
use App\Models\AttendancePunch;
use App\Services\Hrm\Biometric;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageAttendanceDevices extends ManageRecords
{
    use NrListPage;

    protected static string $resource = AttendanceDeviceResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Attendance machines', 'subtitle' => 'Fingerprint / face machines — staff punches come in as attendance', 'icon' => 'heroicon-o-finger-print', 'unit' => 'machines', 'search' => 'Search machine or SN...'];
    }

    public function nrButtons(): array
    {
        $can = AttendanceDeviceResource::canCreate();

        return array_values(array_filter([
            ['label' => 'How to connect', 'icon' => 'heroicon-o-information-circle', 'action' => 'howTo'],
            $can ? ['label' => 'Upload USB file', 'icon' => 'heroicon-o-arrow-up-tray', 'action' => 'usbImport'] : null,
            $can ? ['label' => 'Add machine', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true] : null,
        ]));
    }

    public function nrCards(): array
    {
        $devices = AttendanceDevice::all();

        return [
            ['Machines', $devices->count(), 'pink', 'heroicon-o-finger-print', null],
            ['Online now', $devices->filter->isOnline()->count(), 'green', 'heroicon-o-signal', null],
            ['Punches today', AttendancePunch::whereDate('punched_at', today())->count(), 'blue', 'heroicon-o-clock', null],
            ['Not linked IDs', AttendancePunch::whereNull('employee_id')->distinct()->count('device_user_id'), 'orange', 'heroicon-o-exclamation-triangle', null],
        ];
    }

    public function howToAction(): Action
    {
        return Action::make('howTo')->label('How to connect')->modalHeading('Connect a fingerprint machine')->modalWidth('2xl')
            ->modalSubmitAction(false)->modalCancelActionLabel('Close')
            ->modalContent(fn () => view('filament.partials.attendance-howto', [
                'host' => request()->getHost(), 'unknown' => Biometric::unknownDevices(),
            ]));
    }

    public function usbImportAction(): Action
    {
        return Action::make('usbImport')->label('Upload USB file')->modalHeading('Upload the machine\'s USB file')
            ->modalDescription('On the machine: USB Manager → Download → Attendance data. Upload the file it makes (for example 1_attlog.dat). Punches already saved are skipped.')
            ->form([
                Forms\Components\Select::make('device')->label('From which machine')->required()
                    ->options(fn () => AttendanceDevice::orderBy('name')->pluck('name', 'id')),
                Forms\Components\FileUpload::make('file')->label('File (.dat / .txt)')->required()->disk('local')->directory('imports')->maxSize(20480)
                    ->acceptedFileTypes(['text/plain', 'application/octet-stream', 'text/tab-separated-values']),
            ])
            ->action(function (array $data) {
                $path = \Storage::disk('local')->path($data['file']);
                $rows = Biometric::parse((string) file_get_contents($path));
                \Storage::disk('local')->delete($data['file']);
                $new = app(Biometric::class)->store(AttendanceDevice::findOrFail($data['device']), $rows, 'usb');
                Notification::make()->title($new.' new punches saved')->body(count($rows) ? (count($rows) - $new).' were already there.' : 'No punches found in this file.')
                    ->{count($rows) ? 'success' : 'warning'}()->send();
            });
    }
}
