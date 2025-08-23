<?php

namespace App\Services;

use App\Models\User;
use App\Models\Room;
use Illuminate\Support\Facades\Auth;

class RoomService {

    private function createResponse($user, $room){

        $otherUser = $room->members->first();

        $lastMessage = $room->lastMessage;

        $returnLastMessage = [];
        $statusData = [];
        $totalUnread = 0;

        if($lastMessage){

            if($lastMessage->sender_id == $user->id){
                //  Pengirim: Melihat status pesan sudah dibaca oleh penerima atau belum
                
                $statusData = $lastMessage->statusForOthers
                    ->map(function ($status) use ($lastMessage){
                        return [
                            'receiver' => $status->recipient_id,
                            'status' => $status->status,
                            'readAt' => $status->read_at ? $status->read->toDateString() : null,
                        ];
                    });

            } else {

                //  Penerima: Melihat jumlah pesan yang belum dibaca
                $totalUnread = $room->messages()
                    ->whereHas('statuses', function($query) use ($user){
                        $query->where('recipient_id', $user->id)
                                ->where('status', 'delivered');
                    })->count();
            }

            $returnLastMessage = [
                'id' => $lastMessage->id,
                'type' => $lastMessage->type,
                'message' => $lastMessage->message,
                'createdAt' => $lastMessage->created_at->toDateTimeString(),
                'status' => $statusData,
            ];
        }

        if ($room->type == 'private'){

            return [
                'id' => $room->id,
                'type' => $room->type,
                'name' => $otherUser->name ?? null,
                'avatar' => $otherUser->avatar ?? null,
                'lastMessage' => $returnLastMessage ?? null,
                'totalUnread' => $totalUnread,
            ];

        } else if ($room->type == 'group'){

            return [
                'id' => $room->id,
                'type' => $room->type,
                'name' => $room->name ?? null,
                'avatar' => null,
                'lastMessage' => $returnLastMessage ?? null,
                'totalUnread' => $totalUnread,
            ];
        }
    }

    public function getRooms(string $search = null){
        $user = Auth::user();

        $query = $user->rooms()
            ->with(['members' => function ($query) use ($user) {
                
                //  hanya ambil user lain (untuk private room)
                $query->where('user_id', '!=', $user->id);
            }]);

        if ($search) {
            $query->where(function ($q) use ($user, $search){
                $q->where('type', 'private')
                  ->whereHas('members', function ($memberQuery) use ($user, $search){
                    $memberQuery
                        ->where('user_id', '!=', $user->id)
                        ->where('name', 'like', '%'.$search.'%');
                  })
                  ->orWhere('type', 'group')
                  ->where('name', 'like', '%'.$search.'%');
                  
            });

            // ATAU

            // $query->where(function ($q) use ($user, $search){
            //     $q->where(function ($sub) use ($user, $search){
            //     $sub->where('type', 'private')
            //         ->whereHas('members', function ($memberQuery) use ($user, $search){
            //             $memberQuery->where('user_id', '!=', $user->id)
            //                 ->where('name', 'like', '%'.$search.'%');
            //       });
            //     })->orWhere(function ($sub2) use ($user, $search){
            //         $sub2->where('type', 'group')
            //             ->where('name', 'like', '%'.$search.'%');
            //     });
            // }); 
        }

        return $query->get()->map(function($room) use ($user){

            return $this->createResponse($user, $room);
        });
    }
}