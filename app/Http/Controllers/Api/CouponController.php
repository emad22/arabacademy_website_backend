<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    /**
     * List coupons
     */
    public function index(Request $request): JsonResponse
    {
        $query = Coupon::query();

        if ($request->has('status') && $request->status !== 'all') {
            $query->where('is_active', $request->status === 'active');
        }

        if ($search = $request->get('search')) {
            $query->where('code', 'like', "%{$search}%");
        }

        $coupons = $query->orderBy('id', 'desc')->get();

        return response()->json([
            'success' => true,
            'data'    => $coupons,
        ]);
    }

    /**
     * Store coupon
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code'             => 'required|string|max:50|unique:coupons,code',
            'discount_type'    => 'required|in:percent,fixed',
            'discount_value'   => 'required|numeric|min:0.01',
            'min_order_amount' => 'nullable|numeric|min:0',
            'max_uses'         => 'nullable|integer|min:1',
            'starts_at'        => 'nullable|date',
            'expires_at'       => 'nullable|date|after_or_equal:starts_at',
            'is_active'        => 'nullable|boolean',
        ]);

        $validated['code'] = strtoupper(trim($validated['code']));

        $coupon = Coupon::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Coupon created successfully.',
            'data'    => $coupon,
        ], 201);
    }

    /**
     * Update coupon
     */
    public function update(Request $request, Coupon $coupon): JsonResponse
    {
        $validated = $request->validate([
            'code'             => 'sometimes|required|string|max:50|unique:coupons,code,' . $coupon->id,
            'discount_type'    => 'sometimes|required|in:percent,fixed',
            'discount_value'   => 'sometimes|required|numeric|min:0.01',
            'min_order_amount' => 'nullable|numeric|min:0',
            'max_uses'         => 'nullable|integer|min:1',
            'starts_at'        => 'nullable|date',
            'expires_at'       => 'nullable|date',
            'is_active'        => 'nullable|boolean',
        ]);

        if (!empty($validated['code'])) {
            $validated['code'] = strtoupper(trim($validated['code']));
        }

        $coupon->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Coupon updated successfully.',
            'data'    => $coupon,
        ]);
    }

    /**
     * Toggle status
     */
    public function toggleStatus(Coupon $coupon): JsonResponse
    {
        $coupon->update(['is_active' => !$coupon->is_active]);

        return response()->json([
            'success' => true,
            'message' => 'Status updated.',
            'data'    => $coupon,
        ]);
    }

    /**
     * Delete coupon
     */
    public function destroy(Coupon $coupon): JsonResponse
    {
        $coupon->delete();

        return response()->json([
            'success' => true,
            'message' => 'Coupon deleted successfully.',
        ]);
    }

    /**
     * Public validation endpoint for checkout
     */
    public function validateCoupon(Request $request): JsonResponse
    {
        $code = strtoupper(trim($request->get('code', '')));
        $amount = (float) $request->get('amount', 0);

        $coupon = Coupon::where('code', $code)->first();

        if (!$coupon || !$coupon->isValid($amount)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired promo code.',
            ], 422);
        }

        $discount = $coupon->discount_type === 'percent'
            ? ($amount * ($coupon->discount_value / 100))
            : min($coupon->discount_value, $amount);

        return response()->json([
            'success'  => true,
            'code'     => $coupon->code,
            'type'     => $coupon->discount_type,
            'value'    => $coupon->discount_value,
            'discount' => round($discount, 2),
        ]);
    }
}
