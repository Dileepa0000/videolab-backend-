<?php

namespace App\Http\Controllers;

use App\Models\PostPurchases;
use App\Models\Posts;
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PostPurchaseController extends Controller
{
    public function unlockPost(Request $request)
    {
        $request->validate([
            'user_id' => 'required|numeric',
            'post_id' => 'required|numeric',
        ]);

        $user = Users::find($request->user_id);
        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'User not found',
            ]);
        }

        $post = Posts::find($request->post_id);
        if (!$post) {
            return response()->json([
                'status' => false,
                'message' => 'Post not found',
            ]);
        }

        // If post is not paid or price is 0, consider it unlocked
        if ($post->is_paid == 0 || $post->video_price <= 0) {
            return response()->json([
                'status' => true,
                'message' => 'Post is free to watch',
                'is_unlocked' => true,
            ]);
        }

        // Check if already purchased
        $alreadyPurchased = PostPurchases::where('user_id', $user->id)
            ->where('post_id', $post->id)
            ->exists();

        if ($alreadyPurchased || $post->user_id == $user->id) {
            return response()->json([
                'status' => true,
                'message' => 'Post already unlocked',
                'is_unlocked' => true,
            ]);
        }

        // Check user coin balance
        $price = intval($post->video_price);
        if ($user->coin < $price) {
            return response()->json([
                'status' => false,
                'message' => 'Insufficient coin balance. Please recharge coins to unlock.',
                'user_coin' => $user->coin,
                'video_price' => $price,
            ]);
        }

        // Execute atomic purchase transaction
        DB::transaction(function () use ($user, $post, $price) {
            // Deduct coins from buyer
            $user->decrement('coin', $price);

            // Credit coins to creator
            if ($post->user_id) {
                Users::where('id', $post->user_id)->increment('coin', $price);
            }

            // Create purchase record
            PostPurchases::create([
                'user_id' => $user->id,
                'post_id' => $post->id,
                'creator_id' => $post->user_id,
                'price' => $price,
            ]);
        });

        $user->refresh();

        return response()->json([
            'status' => true,
            'message' => 'Post unlocked successfully!',
            'is_unlocked' => true,
            'user_coin' => $user->coin,
        ]);
    }

    public function checkPostAccess(Request $request)
    {
        $userId = $request->input('user_id');
        $postId = $request->input('post_id');

        $post = Posts::find($postId);
        if (!$post) {
            return response()->json(['status' => false, 'message' => 'Post not found']);
        }

        if ($post->is_paid == 0 || $post->user_id == $userId) {
            return response()->json(['status' => true, 'is_unlocked' => true]);
        }

        $purchased = PostPurchases::where('user_id', $userId)
            ->where('post_id', $postId)
            ->exists();

        return response()->json([
            'status' => true,
            'is_unlocked' => $purchased,
            'price' => $post->video_price,
        ]);
    }
}
