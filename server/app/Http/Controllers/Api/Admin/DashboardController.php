<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Order;
// use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Category;
// use Carbon\Carbon;
// use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(){


        $usersCount=User::count();
        // $ordersCount=Order::count();
        $productsCount=Product::count();
        $categoriesCount=Category::count();

        $ordersCount = Order::pluck('status')->countBy();

        // $pendingOrders = Order::where('status','pending')
        // ->count();
        // $processingOrders = Order::where('status','processing')
        // ->count();
        // $completedOrders = Order::where('status','completed')
        // ->count();
        // $cancelledOrders = Order::where('status','cancelled')
        // ->count();

        $salesLabels = [];
        $salesData = [];
        $start = now()->startOfMonth()->subMonths(5);
        $orders = Order::where('status', 'completed')
            ->where('created_at', '>=', $start)
            ->get(['created_at', 'total_price']);

        $salesByMonth = $orders
            ->groupBy(fn ($order) => $order->created_at->format('Y-m'))
            ->map(fn ($group) => $group->sum('total_price'));
        for ($i = 5; $i >= 0; $i--) {
            $date = now()->startOfMonth()->subMonths($i);

            $salesLabels[] = $date->format('M');
            $salesData[]   = (float) $salesByMonth->get($date->format('Y-m'), 0);
        }
        // for ($i = 5; $i >= 0; $i--) {

        //     $date = Carbon::now()->subMonths($i);

        //     // Month name
        //     $salesLabels[] = $date->format('M');

        //     // Total sales for this month
        //     // $salesData[] = OrderItem::whereHas('order', function ($query) use ($date) {

        //     //         $query->where('status','completed')
        //     //             ->whereYear('created_at', $date->year)
        //     //             ->whereMonth('created_at', $date->month);

        //     //     })->sum('price_snapshot');
        //     $salesData[] = Order::where('status', 'completed')
        //         ->whereYear('created_at', $date->year)
        //         ->whereMonth('created_at', $date->month)
        //         ->sum('total_price');


        // }

        $categoriesData = Category::withCount('products')
            ->orderByDesc('products_count')
            ->get();

        $categoryLabels = $categoriesData->pluck('name');

        $categoryData = $categoriesData->pluck('products_count');
        


        return response()->json([
            // 'categories' => $categories, 
            'usersCount'=>$usersCount,
            'ordersCount'=>$ordersCount->sum(),
            'productsCount'=>$productsCount,
            'categoriesCount'=>$categoriesCount,
            'salesLabels'=>$salesLabels,
            'salesData'=>$salesData,
            'pendingOrders'=>$ordersCount->get('pending', 0),
            'processingOrders'=>$ordersCount->get('processing', 0),
            'completedOrders'=>$ordersCount->get('completed', 0),
            'cancelledOrders'=>$ordersCount->get('cancelled', 0),
            'categoryLabels'=>$categoryLabels,
            'categoryData'=>$categoryData
        ]);

    }
}
