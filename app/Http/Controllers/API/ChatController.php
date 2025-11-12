<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ChatController extends Controller
{
    public function index(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $query = Chat::query()->with(['student', 'instructor', 'category'])->latest();

        if ($user->isAdmin()) {
            // Admin can view all chats, optionally filter by status/instructor.
            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }
            if ($request->filled('instructor_id')) {
                $query->where('instructor_id', $request->integer('instructor_id'));
            }
        } elseif ($user->isInstructor()) {
            $query->where(function ($inner) use ($user) {
                $inner->where('instructor_id', $user->id)
                    ->orWhereHas('category.instructors', fn ($q) => $q->where('users.id', $user->id));
            });
        } else {
            $query->where('student_id', $user->id);
        }

        $chats = $query->paginate($request->integer('per_page', 20));

        return response()->json($chats);
    }

    public function store(Request $request)
    {
        $user = $this->ensureStudent($request->user());

        $validated = $request->validate([
            'subject' => ['nullable', 'string', 'max:255'],
            'message' => ['required_without:attachment', 'nullable', 'string'],
            'attachment' => ['nullable', 'file', 'max:4096'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'exam_id' => ['nullable', 'exists:exams,id'],
        ]);

        $attachmentPath = $this->storeAttachment($request);

        $chat = DB::transaction(function () use ($user, $validated, $attachmentPath) {
            $chat = Chat::create([
                'student_id' => $user->id,
                'category_id' => $validated['category_id'] ?? null,
                'exam_id' => $validated['exam_id'] ?? null,
                'subject' => $validated['subject'] ?? null,
                'status' => 'open',
            ]);

            ChatMessage::create([
                'chat_id' => $chat->id,
                'sender_id' => $user->id,
                'message_type' => $attachmentPath ? 'attachment' : 'text',
                'message' => $validated['message'] ?? null,
                'attachment_path' => $attachmentPath,
                'delivered_at' => Carbon::now(),
            ]);

            return $chat;
        });

        return response()->json($chat->load(['messages.sender']), Response::HTTP_CREATED);
    }

    public function show(Request $request, Chat $chat)
    {
        $this->authorizeChatAccess($request->user(), $chat);

        return response()->json($chat->load(['messages.sender', 'student', 'instructor']));
    }

    public function reply(Request $request, Chat $chat)
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $this->authorizeChatAccess($user, $chat);

        $validated = $request->validate([
            'message' => ['required_without:attachment', 'nullable', 'string'],
            'attachment' => ['nullable', 'file', 'max:4096'],
        ]);

        $attachmentPath = $this->storeAttachment($request);

        $message = ChatMessage::create([
            'chat_id' => $chat->id,
            'sender_id' => $user->id,
            'message_type' => $attachmentPath ? 'attachment' : 'text',
            'message' => $validated['message'] ?? null,
            'attachment_path' => $attachmentPath,
            'delivered_at' => Carbon::now(),
        ]);

        if ($chat->status === 'open' && $user->isInstructor()) {
            $chat->update([
                'status' => 'assigned',
                'instructor_id' => $chat->instructor_id ?? $user->id,
                'assigned_at' => Carbon::now(),
            ]);
        }

        return response()->json($message->load('sender'));
    }

    public function assign(Request $request, Chat $chat)
    {
        $user = $request->user();
        abort_unless($user && $user->isAdmin(), Response::HTTP_FORBIDDEN);

        $validated = $request->validate([
            'instructor_id' => ['required', 'exists:users,id'],
        ]);

        $instructor = User::where('id', $validated['instructor_id'])->firstOrFail();
        abort_unless($instructor->isInstructor(), Response::HTTP_BAD_REQUEST, 'Assigned user must be an instructor.');

        $chat->update([
            'instructor_id' => $instructor->id,
            'status' => 'assigned',
            'assigned_at' => Carbon::now(),
        ]);

        return response()->json($chat->fresh(['instructor']));
    }

    public function resolve(Request $request, Chat $chat)
    {
        $user = $request->user();
        abort_unless($user && ($user->isAdmin() || $chat->instructor_id === $user->id), Response::HTTP_FORBIDDEN);

        $chat->update([
            'status' => 'resolved',
            'resolved_at' => Carbon::now(),
        ]);

        return response()->json([
            'message' => 'Chat marked as resolved.',
            'chat' => $chat->fresh(),
        ]);
    }

    protected function authorizeChatAccess(User $user, Chat $chat): void
    {
        abort_unless(
            $user->isAdmin()
                || $chat->student_id === $user->id
                || $chat->instructor_id === $user->id,
            Response::HTTP_FORBIDDEN
        );
    }

    protected function ensureStudent(?User $user): User
    {
        abort_unless($user && $user->isStudent(), Response::HTTP_FORBIDDEN, 'Only students can raise doubts.');

        return $user;
    }

    protected function storeAttachment(Request $request): ?string
    {
        if (! $request->hasFile('attachment')) {
            return null;
        }

        $path = $request->file('attachment')->store('chat_attachments', 'public');

        return Storage::disk('public')->url($path);
    }
}
