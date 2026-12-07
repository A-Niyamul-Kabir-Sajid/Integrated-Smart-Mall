<?php

namespace App\Modules\ShopOwnerOperations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\ProductsCatalogue\Models\ShopProduct;
use App\Modules\PurchaseVerification\DTOs\IssuedCredentialData;
use App\Modules\PurchaseVerification\Models\Purchase;
use App\Modules\PurchaseVerification\Models\PurchaseItem;
use App\Modules\PurchaseVerification\Services\PurchaseService;
use App\Modules\PurchaseVerification\Services\VerificationCredentialService;
use App\Modules\ShopOwnerOperations\Enums\ReturnKind;
use App\Modules\ShopOwnerOperations\Models\ListingStock;
use App\Modules\ShopOwnerOperations\Services\ReceiptService;
use App\Modules\ShopOwnerOperations\Services\ReturnService;
use App\Modules\ShopOwnerOperations\Services\SaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Counter sales of one shop: record a sale (its review keys are shown once), read it and its
 * receipt, replace a lost review key, void a mistake. Routes require the orders area for the
 * shop in the URL; a sale of another shop is not found through it.
 */
class SaleController extends Controller
{
    public function __construct(private SaleService $sales, private PurchaseService $purchases, private ReceiptService $receipts, private ReturnService $returns, private VerificationCredentialService $credentials) {}

    public function index(Request $request, Shop $shop): View
    {
        return view('shop-owner.sales.index', ['shop' => $shop, 'purchases' => $this->purchases->listForShop($request->user(), $shop)]);
    }

    public function create(Shop $shop): View
    {
        $listings = ShopProduct::query()->where('shop_id', $shop->getKey())->where('status', 'active')->with('variant.product')->orderBy('seller_sku')->limit(200)->get();

        return view('shop-owner.sales.create', [
            'shop' => $shop,
            'listings' => $listings,
            'onHand' => ListingStock::query()->whereIn('shop_product_id', $listings->modelKeys())->pluck('on_hand', 'shop_product_id')->map(fn ($count): int => (int) $count)->all(),
        ]);
    }

    public function store(Request $request, Shop $shop): RedirectResponse
    {
        $data = $request->validate([
            'buyer_contact' => ['nullable', 'string', 'max:254'],
            'receipt_ref' => ['nullable', 'string', 'max:120'],
            'lines' => ['required', 'array'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:0', 'max:'.PurchaseService::MAX_QUANTITY],
            'lines.*.unit_price_amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.line_discount_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $items = collect($data['lines'])
            ->filter(fn ($line): bool => (int) ($line['quantity'] ?? 0) > 0)
            ->map(fn ($line, $listingId): array => [
                'shop_product_id' => (string) $listingId,
                'quantity' => (int) $line['quantity'],
                'unit_price_amount' => $line['unit_price_amount'] ?? null,
                'line_discount_amount' => $line['line_discount_amount'] ?? null,
            ])->values()->all();

        $sale = $this->sales->record($request->user(), $shop, [
            'items' => $items,
            'buyer_contact' => $data['buyer_contact'] ?? null,
            'receipt_ref' => $data['receipt_ref'] ?? null,
        ]);

        return redirect()->route('workspace.sales.show', [$shop, $sale->purchase])
            ->with('status', __('The sale was recorded and stock was updated. Give the customer the review keys below now.'))
            ->with('review_keys', array_map($this->flashable(...), $sale->reviewKeys));
    }

    public function show(Request $request, Shop $shop, Purchase $shopPurchase): View
    {
        $purchase = $this->purchases->findForShop($request->user(), $shop, $shopPurchase->getKey());

        return view('shop-owner.sales.show', [
            'shop' => $shop,
            'purchase' => $purchase->load(['items', 'buyer:user_id,display_name']),
            'mallSlug' => $shop->loadMissing('mall')->mall->slug,
            'reviewKeys' => $this->credentials->summariesForShop($request->user(), $purchase),
            'receipt' => $this->receipts->forPurchase($purchase),
            'returnForm' => [
                'blocked' => $this->returns->eligibility($purchase),
                'committed' => $this->returns->committedQuantities($purchase),
                'kinds' => ReturnKind::cases(),
                'action' => route('workspace.returns.store', [$shop, $purchase]),
            ],
        ]);
    }

    public function receipt(Request $request, Shop $shop, Purchase $shopPurchase): View
    {
        $purchase = $this->purchases->findForShop($request->user(), $shop, $shopPurchase->getKey());

        return view('receipts.show', ['purchase' => $purchase->load('shop.mall'), 'receipt' => $this->receipts->forPurchase($purchase), 'backUrl' => route('workspace.sales.show', [$shop, $purchase])]);
    }

    public function reviewKey(Request $request, Shop $shop, Purchase $shopPurchase, PurchaseItem $item): RedirectResponse
    {
        abort_unless($item->purchase_id === $shopPurchase->getKey(), 404);

        $issued = $this->sales->issueReviewKey($request->user(), $item);
        $issued->token->setRelation('purchaseItem', $item);

        return back()
            ->with('status', __('A new review key was issued; any earlier key of this line no longer works. Give it to the customer now.'))
            ->with('review_keys', [$this->flashable($issued)]);
    }

    /**
     * What the sale page needs to show a just-issued key once. It lives in the session only
     * until the next page is shown.
     *
     * @return array{line: int, label: string, listing: string, secret: string, expires_at: string}
     */
    private function flashable(IssuedCredentialData $issued): array
    {
        $item = $issued->token->purchaseItem;

        return [
            'line' => $item->line_no,
            'label' => $item->product_label_snapshot,
            'listing' => $item->shop_product_id,
            'secret' => $issued->secret,
            'expires_at' => $issued->token->expires_at->toIso8601String(),
        ];
    }

    public function void(Request $request, Shop $shop, Purchase $shopPurchase): RedirectResponse
    {
        $this->sales->void($request->user(), $shopPurchase, (string) $request->input('reason'));

        return back()->with('status', __('The sale was voided and the goods are back in stock.'));
    }
}
