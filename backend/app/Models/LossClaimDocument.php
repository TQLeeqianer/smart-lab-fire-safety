<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A paper that goes with a claim: the police report, the Bomba report, an invoice, a quotation. */
class LossClaimDocument extends Model
{
    public const KINDS = [
        'police_report' => 'Police report',
        'bomba_report' => 'Bomba fire report (SLKK)',
        'invoice' => 'Purchase invoice',
        'quotation' => 'Repair or replacement quotation',
        'other' => 'Other (lab report, bank statement)',
    ];

    protected $fillable = ['loss_claim_id', 'kind', 'path', 'original_name', 'uploaded_by'];

    public function claim(): BelongsTo
    {
        return $this->belongsTo(LossClaim::class, 'loss_claim_id');
    }
}
