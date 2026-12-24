<?php

namespace App\Http\Controllers;

use App\Layanan\Asisten;
use App\Models\ObrolanAi;
use App\Models\Pengaturan;
use Illuminate\Http\Request;

class AsistenController extends Controller
{
    public function index()
    {
        return view('saya.asisten', ['obrolan' => ObrolanAi::where('user_id', $this->u()->id)->latest('id')->limit(20)->get()->reverse()->values(), 'ai' => Pengaturan::nyala('ai_aktif')]);
    }

    public function tanya(Request $r)
    {
        Asisten::jawab($this->u(), $r->validate(['tanya' => 'required|string|max:1000'], [], ['tanya' => 'pertanyaan'])['tanya']);

        return redirect('/saya/asisten#terakhir');
    }

    public function bersihkan()
    {
        ObrolanAi::where('user_id', $this->u()->id)->delete();

        return back()->with('ok', 'Riwayat dihapus.');
    }
}
