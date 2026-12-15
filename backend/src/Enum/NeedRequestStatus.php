<?php
declare(strict_types=1);
namespace App\Enum;
enum NeedRequestStatus: string {
 case DRAFT = 'draft'; case SUBMITTED = 'submitted'; case IN_REVIEW = 'in_review';
 case COMPLEMENT_REQUIRED = 'complement_required'; case APPROVED = 'approved'; case REJECTED = 'rejected';
}
