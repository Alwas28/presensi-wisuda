<?php

namespace App\Http\Controllers;

use App\Enums\InvitationStatus;
use App\Models\Event;
use App\Models\Invitation;
use App\Models\Setting;
use App\Services\AcademicInfo;
use App\Services\InvitationPdf;
use App\Services\QrCodeRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class InvitationController extends Controller
{
    /**
     * Sticker sheet layouts in millimetres. "stiker" is the 2 × 5 label sheet used for graduation invitations.
     *
     * @var array<string, array<string, string|float>>
     */
    private const array StickerSheets = [
        'stiker' => [
            'name' => 'Lembar stiker 2 × 5 (15,4 × 20 cm)',
            'kertas_lebar' => 154, 'kertas_tinggi' => 200, 'kolom' => 2, 'baris' => 5,
            'lebar' => 75, 'tinggi' => 38, 'margin_kiri' => 1.5, 'margin_atas' => 2.5, 'jarak_kolom' => 1.5, 'jarak_baris' => 1.5,
        ],
        'a4' => [
            'name' => 'Kertas A4 biasa (dipotong manual)',
            'kertas_lebar' => 210, 'kertas_tinggi' => 297, 'kolom' => 2, 'baris' => 7,
            'lebar' => 76, 'tinggi' => 36, 'margin_kiri' => 27.5, 'margin_atas' => 13.5, 'jarak_kolom' => 3, 'jarak_baris' => 3,
        ],
    ];

    public function __construct(private QrCodeRenderer $qr) {}

    public function qr(Event $event, Invitation $invitation, string $format): Response
    {
        Gate::authorize('manage-event', $event);
        abort_unless($invitation->event_id === $event->id, 404);

        $invitation->load('guest');
        $filename = 'QR-'.$invitation->code.'-'.Str::slug($invitation->guest->name);

        if ($format === 'png') {
            return response($this->qr->png($invitation->publicUrl()), 200, [
                'Content-Type' => 'image/png',
                'Content-Disposition' => "attachment; filename=\"{$filename}.png\"",
            ]);
        }

        return response($this->qr->svg($invitation->publicUrl(), 600), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => "attachment; filename=\"{$filename}.svg\"",
        ]);
    }

    /**
     * Printable invitation cards with QR codes.
     */
    public function print(Request $request, Event $event): View
    {
        Gate::authorize('manage-event', $event);

        $invitations = Invitation::query()
            ->where('event_id', $event->id)
            ->where('status', InvitationStatus::Active)
            ->when($request->filled('category'), fn ($query) => $query->whereHas('guest', fn ($guest) => $guest->where('guest_category_id', $request->integer('category'))))
            ->when($request->filled('ids'), fn ($query) => $query->whereIn('id', array_map('intval', explode(',', (string) $request->query('ids')))))
            ->with(['guest.category', 'attendees'])
            ->get()
            ->sortBy(fn (Invitation $invitation): string => $invitation->guest->name);

        return view('invitations.print', [
            'event' => $event,
            'invitations' => $invitations,
            'qr' => $this->qr,
            'organization' => Setting::get('organization_name'),
        ]);
    }

    /**
     * Choose the event whose QR stickers will be printed.
     */
    public function labelsIndex(Request $request): View
    {
        $events = $request->user()->manageableEvents()
            ->with('categories')
            ->withCount(['invitations as active_invitations_count' => fn ($query) => $query->where('status', InvitationStatus::Active)])
            ->orderByDesc('starts_at')
            ->get();

        abort_if($events->isEmpty() && ! $request->user()->isAdmin(), 403);

        return view('invitations.labels-index', ['events' => $events]);
    }

    /**
     * QR stickers sized for the address box of the printed graduation invitation.
     */
    public function labels(Request $request, Event $event): View
    {
        Gate::authorize('manage-event', $event);

        $validated = $request->validate([
            'kertas' => ['nullable', 'in:'.implode(',', array_keys(self::StickerSheets))],
            'kertas_lebar' => ['nullable', 'numeric', 'between:50,330'],
            'kertas_tinggi' => ['nullable', 'numeric', 'between:50,330'],
            'kolom' => ['nullable', 'integer', 'between:1,6'],
            'baris' => ['nullable', 'integer', 'between:1,20'],
            'lebar' => ['nullable', 'numeric', 'between:30,150'],
            'tinggi' => ['nullable', 'numeric', 'between:15,100'],
            'margin_kiri' => ['nullable', 'numeric', 'between:0,60'],
            'margin_atas' => ['nullable', 'numeric', 'between:0,60'],
            'jarak_kolom' => ['nullable', 'numeric', 'between:0,30'],
            'jarak_baris' => ['nullable', 'numeric', 'between:0,30'],
            'garis' => ['nullable', 'boolean'],
        ]);

        $sheet = $validated['kertas'] ?? 'stiker';
        $layout = [];

        foreach (self::StickerSheets[$sheet] as $key => $default) {
            $layout[$key] = $key === 'name' ? $default : (float) ($validated[$key] ?? $default);
        }

        $invitations = Invitation::query()
            ->where('event_id', $event->id)
            ->where('status', InvitationStatus::Active)
            ->when($request->filled('category'), fn ($query) => $query->whereHas('guest', fn ($guest) => $guest->where('guest_category_id', $request->integer('category'))))
            ->when($request->filled('ids'), fn ($query) => $query->whereIn('id', array_map('intval', explode(',', (string) $request->query('ids')))))
            ->with(['guest.fieldValues', 'guest.category'])
            ->get()
            ->map(fn (Invitation $invitation): array => [
                'invitation' => $invitation,
                'name' => $invitation->guest->name,
                'caption' => $this->labelCaption($invitation->guest->category?->name),
                ...AcademicInfo::for($event, $invitation->guest),
            ])
            ->sortBy(fn (array $label): string => mb_strtolower(($label['study_program'] ?? '').'|'.$label['name']))
            ->values();

        return view('invitations.labels', [
            'event' => $event,
            'labels' => $invitations,
            'qr' => $this->qr,
            'sheet' => $sheet,
            'sheets' => self::StickerSheets,
            'layout' => $layout,
            'width' => $layout['lebar'],
            'height' => $layout['tinggi'],
            'showCutLines' => (bool) ($validated['garis'] ?? true),
            'hostIsLocal' => $this->isLocalHost($request->getHost()),
        ]);
    }

    /**
     * Public invitation page opened from the QR link.
     */
    public function public(string $token): View
    {
        $invitation = $this->findByToken($token);
        $academic = AcademicInfo::for($invitation->event, $invitation->guest);
        $showAlumni = auth()->guest()
            && $invitation->status === InvitationStatus::Active
            && ($academic['nim'] !== null || $academic['study_program'] !== null);

        return view('invitations.public', [
            'invitation' => $invitation,
            'event' => $invitation->event,
            'alumni' => $showAlumni ? $academic : null,
            'pdfUrl' => auth()->guest() && $invitation->status === InvitationStatus::Active ? route('invitations.public.pdf', $token) : null,
            'qrSvg' => $this->qr->svg($invitation->publicUrl(), 230),
            'organization' => Setting::get('organization_name'),
        ]);
    }

    /**
     * The public invitation as a PDF file, for guests to keep on their phone.
     */
    public function publicPdf(string $token, InvitationPdf $pdf): Response
    {
        $invitation = $this->findByToken($token);
        abort_unless($invitation->status === InvitationStatus::Active, 404);

        $content = $pdf->render(
            $invitation,
            AcademicInfo::for($invitation->event, $invitation->guest),
            (string) Setting::get('organization_name'),
        );
        $filename = 'Undangan-'.(Str::slug($invitation->guest->name) ?: $invitation->code).'.pdf';

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private function findByToken(string $token): Invitation
    {
        return Invitation::query()
            ->where('token_hash', Invitation::hashToken($token))
            ->with(['event.eventType', 'event.fields', 'guest.category', 'guest.fieldValues', 'attendees'])
            ->firstOrFail();
    }

    /**
     * Caption above the guest name: graduates share one wording, other guests show their category.
     */
    private function labelCaption(?string $category): string
    {
        if ($category === null || str_contains(mb_strtolower($category), 'wisuda')) {
            return "Orang Tua/Wali\nWisudawan/Wisudawati";
        }

        return $category;
    }

    /**
     * Whether QR links built on this host only open inside the local network.
     */
    private function isLocalHost(string $host): bool
    {
        return $host === 'localhost'
            || (filter_var($host, FILTER_VALIDATE_IP) !== false
                && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false);
    }
}
