<?php

namespace App\Modules\ChatbotRag\Services\Retrieval;

use App\Modules\ChatbotRag\Models\WordGroup;
use App\Modules\ChatbotRag\Services\Text\TextAnalyzer;

/**
 * Words visitors use for the same thing, in English and Bangla. A question about a "washroom" must
 * find the facility the mall calls a "toilet", and a Bangla question must find text written in
 * English. The fixed list is reviewed by hand; each mall's administrators add their own groups
 * (WordGroup) for the names only their mall uses. Nothing is learnt from questions.
 */
class QueryExpander
{
    /**
     * Each line is one meaning. Lower case; an entry of two to four words is a phrase, matched only
     * when its words stand together in that order.
     */
    private const GROUPS = [
        ['toilet', 'washroom', 'restroom', 'bathroom', 'lavatory', 'wc', 'loo', 'rest room', 'wash room', 'টয়লেট', 'বাথরুম', 'ওয়াশরুম', 'শৌচাগার'],
        ['prayer', 'namaz', 'salah', 'salat', 'mosque', 'pray', 'prayer room', 'prayer hall', 'নামাজ', 'নামাজের', 'মসজিদ'],
        ['atm', 'cashpoint', 'cash', 'cash machine', 'এটিএম', 'বুথ'],
        ['lift', 'elevator', 'লিফট'],
        ['escalator', 'moving stairs', 'এস্কেলেটর', 'চলন্ত সিঁড়ি'],
        ['stairs', 'staircase', 'stairway', 'সিঁড়ি'],
        ['exit', 'gate', 'way out', 'fire exit', 'emergency exit', 'বাহির', 'প্রস্থান', 'গেট'],
        ['entrance', 'entry', 'way in', 'প্রবেশ', 'প্রবেশপথ'],
        ['parking', 'park', 'carpark', 'garage', 'car park', 'parking lot', 'পার্কিং', 'গাড়ি'],
        ['hours', 'hour', 'timing', 'timings', 'time', 'times', 'schedule', 'open', 'opens', 'opening', 'close', 'closes', 'closing', 'closed', 'সময়', 'সময়সূচি', 'খোলা', 'খোলে', 'বন্ধ'],
        ['wifi', 'internet', 'ওয়াইফাই', 'ইন্টারনেট'],
        ['refund', 'return', 'returns', 'exchange', 'ফেরত', 'বদল'],
        ['price', 'prices', 'cost', 'costs', 'fee', 'fees', 'charge', 'charges', 'দাম', 'মূল্য', 'খরচ', 'ফি', 'টাকা'],
        ['shop', 'shops', 'store', 'stores', 'outlet', 'দোকান', 'দোকানে'],
        ['floor', 'level', 'storey', 'তলা', 'তলায়', 'ফ্লোর'],
        ['discount', 'discounts', 'offer', 'offers', 'sale', 'deal', 'deals', 'promotion', 'ছাড়', 'অফার'],
        ['drink', 'drinks', 'beverage', 'beverages', 'পানীয়', 'ড্রিংক'],
        ['cold', 'chilled', 'iced', 'ঠান্ডা'],
        ['coffee', 'কফি'],
        ['tea', 'চা'],
        ['juice', 'জুস', 'শরবত'],
        ['water', 'drinking water', 'water fountain', 'পানি'],
        ['food', 'meal', 'meals', 'eat', 'restaurant', 'lunch', 'dinner', 'খাবার', 'খাওয়া', 'রেস্টুরেন্ট'],
        ['foodcourt', 'food court', 'food hall', 'ফুড কোর্ট'],
        ['ice cream', 'icecream', 'gelato', 'আইসক্রিম'],
        ['bakery', 'pastry', 'pastries', 'বেকারি'],
        ['medicine', 'medicines', 'pharmacy', 'drug', 'chemist', 'drugstore', 'ওষুধ', 'ঔষধ', 'ফার্মেসি'],
        ['first aid', 'medical', 'clinic', 'doctor', 'nurse', 'infirmary', 'চিকিৎসা', 'ডাক্তার'],
        ['book', 'books', 'bookshop', 'bookstore', 'বই'],
        ['shoe', 'shoes', 'sneaker', 'sneakers', 'footwear', 'জুতা', 'জুতো'],
        ['clothes', 'clothing', 'cloth', 'dress', 'wear', 'garment', 'fashion', 'apparel', 'কাপড়', 'পোশাক', 'জামা'],
        ['changing room', 'fitting room', 'trial room', 'dressing room', 'ট্রায়াল রুম'],
        ['phone', 'phones', 'mobile', 'smartphone', 'cellphone', 'ফোন', 'মোবাইল'],
        ['charger', 'chargers', 'charging point', 'charging station', 'চার্জার', 'চার্জিং'],
        ['lost', 'found', 'missing', 'lost and found', 'lost property', 'হারানো', 'হারিয়ে'],
        ['smoking', 'smoke', 'cigarette', 'smoking zone', 'ধূমপান'],
        ['pet', 'pets', 'dog', 'dogs', 'cat', 'পোষা', 'কুকুর'],
        ['wheelchair', 'accessible', 'accessibility', 'disabled', 'stepfree', 'step free', 'ramp', 'হুইলচেয়ার', 'প্রতিবন্ধী'],
        ['baby', 'babies', 'child', 'children', 'kid', 'kids', 'শিশু', 'বাচ্চা'],
        ['baby care', 'nursing room', 'feeding room', 'breastfeeding', 'mother room', 'baby changing'],
        ['stroller', 'pram', 'buggy', 'pushchair', 'স্ট্রলার'],
        ['diaper', 'diapers', 'nappy', 'nappies', 'ডায়াপার'],
        ['playground', 'play area', 'play zone', 'kids zone', 'খেলার জায়গা'],
        ['arcade', 'game zone', 'games zone', 'gaming zone'],
        ['cinema', 'movie', 'movies', 'film', 'films', 'theatre', 'theater', 'multiplex', 'সিনেমা', 'মুভি'],
        ['gym', 'fitness', 'workout', 'জিম'],
        ['salon', 'parlour', 'parlor', 'barber', 'haircut', 'সেলুন', 'পার্লার'],
        ['payment', 'pay', 'card', 'cards', 'bkash', 'nagad', 'পেমেন্ট', 'কার্ড', 'বিকাশ'],
        ['gift card', 'gift voucher', 'voucher', 'vouchers', 'গিফট কার্ড'],
        ['money exchange', 'currency exchange', 'forex'],
        ['help', 'information', 'info', 'desk', 'helpdesk', 'help desk', 'information desk', 'customer service', 'customer care', 'reception', 'সাহায্য', 'তথ্য'],
        ['contact', 'call', 'যোগাযোগ'],
        ['grocery', 'groceries', 'supermarket', 'supershop', 'super shop', 'মুদি', 'বাজার'],
        ['cosmetics', 'beauty', 'makeup', 'skincare', 'প্রসাধনী'],
        ['electronics', 'gadget', 'gadgets', 'ইলেকট্রনিক্স'],
        ['jewellery', 'jewelry', 'jeweller', 'jeweler', 'ornament', 'ornaments', 'গয়না', 'গহনা', 'জুয়েলারি'],
        ['toy', 'toys', 'খেলনা'],
        ['glasses', 'spectacles', 'eyewear', 'optician', 'optical', 'চশমা'],
        ['trolley', 'trolleys', 'cart', 'carts', 'ট্রলি'],
        ['locker', 'lockers', 'cloakroom', 'luggage storage', 'bag storage', 'লকার'],
        ['taxi', 'cab', 'taxi stand', 'ট্যাক্সি'],
        ['delivery', 'home delivery', 'courier', 'ডেলিভারি'],
        ['security', 'guard', 'safety', 'নিরাপত্তা'],
    ];

    private ?Vocabulary $builtIn = null;

    public function __construct(private TextAnalyzer $analyzer) {}

    /**
     * Other single words with the same meaning in the fixed list; empty when the word is in no group.
     * Phrases are left out: the catalogue tools compare one word at a time.
     *
     * @param  string  $word  A word as TextAnalyzer returns it (lower case, normalised)
     * @return list<string>
     */
    public function alternatives(string $word): array
    {
        $this->builtIn ??= new Vocabulary(self::GROUPS, $this->analyzer);

        return array_values(array_filter($this->builtIn->alternatives($word), fn (string $other): bool => ! str_contains($other, ' ')));
    }

    /**
     * The fixed list together with the groups the mall's administrators added.
     */
    public function vocabulary(string $mallId): Vocabulary
    {
        $mallGroups = WordGroup::query()->where('mall_id', $mallId)->orderBy('created_at')->pluck('words')->all();

        return new Vocabulary([...self::GROUPS, ...array_values(array_filter($mallGroups, 'is_array'))], $this->analyzer);
    }
}
