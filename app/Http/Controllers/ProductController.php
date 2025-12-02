<?php

namespace App\Http\Controllers;

use App\Repositories\ProductRepository;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(private ProductRepository $repo)
    {
    }

    public function index()
    {
        return response()->json($this->repo->listAll());
    }

    public function show(Product $product)
    {
        $data = $this->repo->getById($product->id);
        if (!$data) {
            return response()->json(['message' => 'Not found'], 404);
        }
        return response()->json($data);
    }
}
