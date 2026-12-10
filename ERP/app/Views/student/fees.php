<?php
/**
 * Kalavanta Edutech - Student Fees, Invoices & Payment Portal
 * DB-driven metrics, invoices list with partial/unpaid/paid states, interactive payment modal, and printable receipts.
 */
$studentName = $student['name'] ?? \App\Core\Session::get('user_name', 'Student');
$rollNo = $student['roll_no'] ?? '';
$pendingVerTotal = (float)($totalPendingVerification ?? 0.0);
?>

<div class="fees-desk-wrapper" style="display: flex; flex-direction: column; gap: 22px;">

    <!-- ==================================================== -->
    <!-- 1. TOP 4 METRIC CARDS                                -->
    <!-- ==================================================== -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 18px;">

        <!-- Card 1: Outstanding Balance -->
        <div style="background: #ffffff; border: 1px solid <?= $outstandingBalance > 0 ? '#fde68a' : '#d9ebd9' ?>; border-radius: 18px; padding: 20px 22px; box-shadow: 0 1px 4px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; gap: 14px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: <?= $outstandingBalance > 0 ? '#fef3c7' : '#eaf5ee' ?>; color: <?= $outstandingBalance > 0 ? '#b45309' : '#2d6a4f' ?>; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                            <rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>
                        </svg>
                    </div>
                    <span style="font-size: 0.78rem; font-weight: 600; color: #627467;">Outstanding Balance</span>
                </div>
                <div style="font-size: 1.55rem; font-weight: 800; color: <?= $outstandingBalance > 0 ? '#92400e' : '#183324' ?>; margin: 8px 0 2px 0; font-variant-numeric: tabular-nums; line-height: 1;">
                    ₹<?= number_format($outstandingBalance, 2) ?>
                </div>
                <div style="font-size: 0.72rem; color: <?= $outstandingBalance > 0 ? '#b45309' : '#2d6a4f' ?>; font-weight: 700;">
                    <?= $pendingCount ?> pending invoice<?= $pendingCount === 1 ? '' : 's' ?>
                </div>
            </div>
        </div>

        <!-- Card 2: Total Paid -->
        <div style="background: #ffffff; border: 1px solid #d9ebd9; border-radius: 18px; padding: 20px 22px; box-shadow: 0 1px 4px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; gap: 14px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #eaf5ee; color: #2d6a4f; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <span style="font-size: 0.78rem; font-weight: 600; color: #627467;">Total Paid</span>
                </div>
                <div style="font-size: 1.55rem; font-weight: 800; color: #183324; margin: 8px 0 2px 0; font-variant-numeric: tabular-nums; line-height: 1;">
                    ₹<?= number_format($totalPaid, 2) ?>
                </div>
                <div style="font-size: 0.72rem; color: #2d6a4f; font-weight: 700;">
                    <?= count(array_filter($payments, fn($x) => ($x['status'] ?? 'verified') === 'verified')) ?> verified transaction(s)
                    <?php if ($pendingVerTotal > 0): ?>
                        &middot; <span style="color:#b45309;">₹<?= number_format($pendingVerTotal, 2) ?> pending</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Card 3: Total Billed -->
        <div style="background: #ffffff; border: 1px solid #e5ece6; border-radius: 18px; padding: 20px 22px; box-shadow: 0 1px 4px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; gap: 14px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #f1f5f9; color: #334155; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                    </div>
                    <span style="font-size: 0.78rem; font-weight: 600; color: #627467;">Total Billed</span>
                </div>
                <div style="font-size: 1.55rem; font-weight: 800; color: #183324; margin: 8px 0 2px 0; font-variant-numeric: tabular-nums; line-height: 1;">
                    ₹<?= number_format($totalBilled, 2) ?>
                </div>
                <div style="font-size: 0.72rem; color: #627467; font-weight: 600;">
                    Across <?= count($fees) ?> invoice<?= count($fees) === 1 ? '' : 's' ?>
                </div>
            </div>
        </div>

        <!-- Card 4: Next Due Date -->
        <div style="background: #ffffff; border: 1px solid #e5ece6; border-radius: 18px; padding: 20px 22px; box-shadow: 0 1px 4px rgba(0,0,0,0.02); display: flex; align-items: center; justify-content: space-between; gap: 14px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; border-radius: 50%; background: #eef2ff; color: #4338ca; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                    </div>
                    <span style="font-size: 0.78rem; font-weight: 600; color: #627467;">Next Due Date</span>
                </div>
                <div style="font-size: 1.35rem; font-weight: 800; color: #183324; margin: 8px 0 2px 0; line-height: 1.1;">
                    <?= htmlspecialchars($nextDueDate) ?>
                </div>
                <div style="font-size: 0.72rem; color: #4338ca; font-weight: 600;">
                    <?= $paidCount ?> completed
                </div>
            </div>
        </div>

    </div>

    <!-- ==================================================== -->
    <!-- 2. FEE INVOICES & PAYMENT ACTION CARD                -->
    <!-- ==================================================== -->
    <div style="background: #ffffff; border: 1px solid #e5ece6; border-radius: 22px; padding: 24px 28px; box-shadow: 0 2px 10px rgba(0,0,0,0.02);">

        <!-- Filter Bar -->
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; margin-bottom: 20px;">
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;" id="feeFilterGroup">
                <button type="button" class="fee-filter-pill active" data-filter="all" onclick="filterFees('all', this)">All Invoices</button>
                <button type="button" class="fee-filter-pill" data-filter="pending" onclick="filterFees('pending', this)">Pending / Partial</button>
                <button type="button" class="fee-filter-pill" data-filter="paid" onclick="filterFees('paid', this)">Paid</button>
            </div>
            <span style="font-size: 0.82rem; color: #627467; font-weight: 600;">
                Student ID: <strong style="color: #183324;"><?= htmlspecialchars($rollNo) ?></strong>
            </span>
        </div>

        <!-- Invoices List -->
        <div id="feesListContainer" style="display: flex; flex-direction: column; gap: 14px;">
            <?php if (empty($fees)): ?>
                <div style="text-align: center; padding: 48px 20px; background: #fafcfa; border: 1px dashed #d1ded4; border-radius: 18px;">
                    <p style="font-size: 1rem; font-weight: 700; color: #183324; margin: 0 0 4px 0;">No fee invoices on your ledger</p>
                    <p style="font-size: 0.84rem; color: #627467; margin: 0;">You currently have no pending or billed charges.</p>
                </div>
            <?php else: ?>
                <?php foreach ($fees as $f): ?>
                    <?php
                        $st = $f['computed_status'];
                        $isPaid = ($st === 'paid');
                        $filterGroup = $isPaid ? 'paid' : 'pending';
                    ?>
                    <div class="fee-row-card"
                         data-status="<?= $filterGroup ?>"
                         data-search="<?= htmlspecialchars(strtolower($f['title'] . ' ' . $st)) ?>"
                         style="background: #ffffff; border: 1px solid #eef3ef; border-radius: 18px; padding: 20px 24px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 18px; transition: all 0.2s ease;">

                        <!-- Left: Icon + Title + Progress & Meta -->
                        <div style="display: flex; align-items: center; gap: 18px; flex: 1; min-width: 280px;">
                            <div style="width: 56px; height: 56px; min-width: 56px; border-radius: 14px; background: <?= $isPaid ? '#eaf5ee' : '#fef3c7' ?>; display: flex; align-items: center; justify-content: center; color: <?= $isPaid ? '#2d6a4f' : '#b45309' ?>;">
                                <?php if ($isPaid): ?>
                                    <svg width="26" height="26" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <?php else: ?>
                                    <svg width="26" height="26" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                                <?php endif; ?>
                            </div>

                            <div style="flex: 1; min-width: 0;">
                                <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 4px;">
                                    <h3 style="font-size: 1.05rem; font-weight: 800; color: #183324; margin: 0;">
                                        <?= htmlspecialchars($f['title']) ?>
                                    </h3>
                                    <?php if ($st === 'paid'): ?>
                                        <span style="font-size: 0.7rem; font-weight: 800; background: #eaf5ee; color: #1c4b32; padding: 3px 10px; border-radius: 9999px; text-transform: uppercase;">Paid</span>
                                    <?php elseif ($st === 'partial'): ?>
                                        <span style="font-size: 0.7rem; font-weight: 800; background: #fef3c7; color: #92400e; padding: 3px 10px; border-radius: 9999px; text-transform: uppercase;">Partial</span>
                                    <?php else: ?>
                                        <span style="font-size: 0.7rem; font-weight: 800; background: #fee2e2; color: #991b1b; padding: 3px 10px; border-radius: 9999px; text-transform: uppercase;"><?= $f['is_overdue'] ? 'Overdue' : 'Unpaid' ?></span>
                                    <?php endif; ?>
                                </div>

                                <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 16px; font-size: 0.82rem; color: #627467; font-weight: 600;">
                                    <span>Total: <strong style="color: #183324;">₹<?= number_format($f['amount_num'], 2) ?></strong></span>
                                    <span>Verified Paid: <strong style="color: #2d6a4f;">₹<?= number_format($f['paid_num'], 2) ?></strong></span>
                                    <?php if (($f['pending_num'] ?? 0) > 0): ?>
                                        <span>Pending Verification: <strong style="color: #d97706;">₹<?= number_format((float)$f['pending_num'], 2) ?></strong></span>
                                    <?php endif; ?>
                                    <?php if (!$isPaid): ?>
                                        <span>Due Balance: <strong style="color: #b45309;">₹<?= number_format($f['balance_num'], 2) ?></strong></span>
                                    <?php endif; ?>
                                    <span>Due Date: <?= htmlspecialchars($f['formatted_due']) ?></span>
                                </div>

                                <?php if ($st === 'partial'): ?>
                                    <div style="margin-top: 8px; max-width: 280px; height: 5px; background: #edf2ed; border-radius: 999px; overflow: hidden;">
                                        <div style="width: <?= (int)$f['progress_pct'] ?>%; height: 100%; background: #2d6a4f; border-radius: 999px;"></div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Right: Pay Now / Paid Badge -->
                        <div style="flex-shrink: 0;">
                            <?php $submittableBalance = max(0.0, round($f['balance_num'] - (float)($f['pending_num'] ?? 0), 2)); ?>
                            <?php if ($isPaid): ?>
                                <span style="display: inline-flex; align-items: center; gap: 6px; background: #eaf5ee; color: #1e7046; border: 1px solid #b6dec2; border-radius: 9999px; padding: 9px 22px; font-size: 0.84rem; font-weight: 700;">
                                    <span>Settled</span>
                                    <span>✓</span>
                                </span>
                            <?php elseif ($submittableBalance <= 0.01): ?>
                                <span style="display: inline-flex; align-items: center; gap: 6px; background: #fef3c7; color: #92400e; border: 1px solid #fde68a; border-radius: 9999px; padding: 9px 18px; font-size: 0.82rem; font-weight: 700;">
                                    Pending Verification
                                </span>
                            <?php else: ?>
                                <button type="button"
                                        class="fee-pay-pill"
                                        onclick='openPaymentModal(<?= json_encode([
                                            "id" => (int)$f["id"],
                                            "title" => $f["title"],
                                            "amount" => $f["amount_num"],
                                            "paid" => $f["paid_num"],
                                            "balance" => $submittableBalance,
                                            "due_date" => $f["formatted_due"],
                                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                                    <span>Submit Payment ₹<?= number_format($submittableBalance, 2) ?></span>
                                    <span>&rarr;</span>
                                </button>
                            <?php endif; ?>
                        </div>

                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- ==================================================== -->
    <!-- 3. PAYMENT HISTORY & RECEIPTS TABLE                  -->
    <!-- ==================================================== -->
    <div style="background: #ffffff; border: 1px solid #e5ece6; border-radius: 22px; padding: 24px 28px; box-shadow: 0 2px 10px rgba(0,0,0,0.02);">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 18px; padding-bottom: 14px; border-bottom: 1px solid #edf2ed;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="#2d6a4f" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <h3 style="font-size: 1.05rem; font-weight: 700; color: #183324; margin: 0;">
                    Payment History (<?= count($payments) ?> Transactions)
                </h3>
            </div>
        </div>

        <?php if (empty($payments)): ?>
            <p style="font-size: 0.86rem; color: #627467; text-align: center; padding: 24px 0; margin: 0;">No payments recorded yet.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
                    <thead>
                        <tr style="border-bottom: 1px solid #edf2ed; text-align: left; color: #627467; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.4px;">
                            <th style="padding: 10px 12px;">Txn Ref</th>
                            <th style="padding: 10px 12px;">Invoice / Fee</th>
                            <th style="padding: 10px 12px;">Method</th>
                            <th style="padding: 10px 12px;">Status</th>
                            <th style="padding: 10px 12px;">Submitted At</th>
                            <th style="padding: 10px 12px;">Amount</th>
                            <th style="padding: 10px 12px; text-align: right;">Receipt</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $p): ?>
                            <?php $pStatus = (string)($p['status'] ?? 'verified'); ?>
                            <tr class="payment-history-row" data-search="<?= htmlspecialchars(strtolower(($p['txn_ref'] ?? '') . ' ' . $p['fee_title'] . ' ' . $p['method'] . ' ' . $pStatus)) ?>" style="border-bottom: 1px solid #f4f7f4;">
                                <td style="padding: 14px 12px; font-family: 'JetBrains Mono', monospace; font-weight: 700; color: #1c4b32;">
                                    <?= htmlspecialchars($p['txn_ref'] ?: ('PAY-' . $p['id'])) ?>
                                </td>
                                <td style="padding: 14px 12px; font-weight: 600; color: #183324;">
                                    <?= htmlspecialchars($p['fee_title']) ?>
                                </td>
                                <td style="padding: 14px 12px; color: #627467;">
                                    <?= htmlspecialchars($p['method']) ?>
                                </td>
                                <td style="padding: 14px 12px;">
                                    <?php if ($pStatus === 'verified'): ?>
                                        <span style="font-size: 0.72rem; font-weight: 800; background: #eaf5ee; color: #1c4b32; padding: 3px 10px; border-radius: 999px;">Verified</span>
                                    <?php elseif ($pStatus === 'rejected'): ?>
                                        <span style="font-size: 0.72rem; font-weight: 800; background: #fee2e2; color: #991b1b; padding: 3px 10px; border-radius: 999px;">Rejected</span>
                                    <?php else: ?>
                                        <span style="font-size: 0.72rem; font-weight: 800; background: #fef3c7; color: #92400e; padding: 3px 10px; border-radius: 999px;">Pending Verification</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 14px 12px; color: #627467;">
                                    <?= htmlspecialchars(date('M d, Y · h:i A', strtotime($p['paid_at']))) ?>
                                </td>
                                <td style="padding: 14px 12px; font-weight: 800; color: #183324;">
                                    ₹<?= number_format((float)$p['amount'], 2) ?>
                                </td>
                                <td style="padding: 14px 12px; text-align: right;">
                                    <?php if ($pStatus === 'verified'): ?>
                                        <button type="button"
                                                onclick='openReceiptModal(<?= json_encode([
                                                    "txn_ref" => $p["txn_ref"] ?: ("PAY-" . $p["id"]),
                                                    "fee_title" => $p["fee_title"],
                                                    "method" => $p["method"],
                                                    "amount" => number_format((float)$p["amount"], 2),
                                                    "paid_at" => date("F d, Y · h:i A", strtotime($p["paid_at"])),
                                                    "student_name" => $studentName,
                                                    "roll_no" => $rollNo,
                                                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                                                style="background: #eaf5ee; color: #1c4b32; border: 1px solid #cfe3d4; border-radius: 9999px; padding: 5px 14px; font-size: 0.78rem; font-weight: 700; cursor: pointer;">
                                            View Receipt
                                        </button>
                                    <?php elseif ($pStatus === 'rejected'): ?>
                                        <span style="font-size: 0.76rem; color: #991b1b; font-weight: 600;">Not Verified</span>
                                    <?php else: ?>
                                        <span style="font-size: 0.76rem; color: #92400e; font-weight: 600;">Awaiting Confirmation</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- ==================================================== -->
<!-- PAYMENT CHECKOUT MODAL                               -->
<!-- ==================================================== -->
<div id="paymentModalBackdrop" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.52); backdrop-filter: blur(4px); z-index: 9999; align-items: center; justify-content: center; padding: 20px;">
    <div style="background: #ffffff; border-radius: 22px; width: 100%; max-width: 500px; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); border: 1px solid #e2e8f0;">
        <div style="background: #1c4b32; color: #ffffff; padding: 20px 26px; display: flex; align-items: flex-start; justify-content: space-between;">
            <div>
                <h3 style="font-size: 1.15rem; font-weight: 800; margin: 0;">Complete Fee Payment</h3>
                <p id="pmFeeTitle" style="font-size: 0.82rem; color: #c4decb; margin: 4px 0 0 0;">Invoice Title</p>
            </div>
            <button type="button" onclick="closePaymentModal()" style="background: rgba(255,255,255,0.16); border: none; color: #ffffff; width: 30px; height: 30px; border-radius: 50%; cursor: pointer; font-size: 1rem;">&times;</button>
        </div>

        <form id="feePaymentForm" onsubmit="submitFeePayment(event)" style="padding: 24px 26px; display: flex; flex-direction: column; gap: 16px;">
            <input type="hidden" id="pmFeeId" value="">

            <div style="background: #f4f8f5; border: 1px solid #dce8de; border-radius: 14px; padding: 14px 16px; display: flex; justify-content: space-between; align-items: center;">
                <span style="font-size: 0.82rem; font-weight: 600; color: #526757;">Remaining Balance</span>
                <strong id="pmRemainingText" style="font-size: 1.2rem; font-weight: 800; color: #183324;">₹0.00</strong>
            </div>

            <div>
                <label style="display: block; font-size: 0.76rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; color: #2d4a37; margin-bottom: 6px;">Payment Amount (₹)</label>
                <input type="number" step="0.01" min="1" id="pmAmountInput" required style="width: 100%; box-sizing: border-box; padding: 11px 14px; border: 1px solid #dbe5db; border-radius: 10px; font-size: 0.95rem; font-weight: 700; color: #183324;">
            </div>

            <div>
                <label style="display: block; font-size: 0.76rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; color: #2d4a37; margin-bottom: 6px;">Payment Method</label>
                <select id="pmMethodSelect" style="width: 100%; box-sizing: border-box; padding: 11px 14px; border: 1px solid #dbe5db; border-radius: 10px; font-size: 0.88rem; font-weight: 600; color: #183324; background: #ffffff;">
                    <option value="UPI">UPI (GPay / PhonePe / Paytm)</option>
                    <option value="Net Banking">Net Banking</option>
                    <option value="Bank Transfer">Bank Transfer (NEFT / IMPS)</option>
                    <option value="Payment Gateway">Payment Gateway</option>
                </select>
            </div>

            <div>
                <label style="display: block; font-size: 0.76rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; color: #2d4a37; margin-bottom: 6px;">UTR / Gateway Reference (Optional)</label>
                <input type="text" id="pmRefInput" maxlength="80" placeholder="e.g. UTR4298123456 or Gateway Order ID" style="width: 100%; box-sizing: border-box; padding: 10px 14px; border: 1px solid #dbe5db; border-radius: 10px; font-size: 0.88rem;">
            </div>

            <div>
                <label style="display: block; font-size: 0.76rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; color: #2d4a37; margin-bottom: 6px;">Notes (Optional)</label>
                <input type="text" id="pmNotesInput" maxlength="200" placeholder="Payer name or remarks" style="width: 100%; box-sizing: border-box; padding: 10px 14px; border: 1px solid #dbe5db; border-radius: 10px; font-size: 0.88rem;">
            </div>

            <div style="background: #fefce8; border: 1px solid #fde68a; border-radius: 12px; padding: 10px 14px; font-size: 0.78rem; color: #854d0e; line-height: 1.4;">
                Submissions stay in <strong>Pending Verification</strong> until confirmed by the payment gateway webhook or Accounts office.
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 6px;">
                <button type="button" onclick="closePaymentModal()" style="background: transparent; border: 1px solid #dbe5db; border-radius: 9999px; padding: 9px 20px; font-size: 0.85rem; font-weight: 600; color: #627467; cursor: pointer;">Cancel</button>
                <button type="submit" id="pmSubmitBtn" style="background: #1c4b32; color: #ffffff; border: none; border-radius: 9999px; padding: 10px 24px; font-size: 0.88rem; font-weight: 700; cursor: pointer;">Submit for Verification &rarr;</button>
            </div>
        </form>
    </div>
</div>

<!-- ==================================================== -->
<!-- RECEIPT MODAL                                        -->
<!-- ==================================================== -->
<div id="receiptModalBackdrop" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.52); backdrop-filter: blur(4px); z-index: 9999; align-items: center; justify-content: center; padding: 20px;">
    <div style="background: #ffffff; border-radius: 22px; width: 100%; max-width: 460px; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);">
        <div id="printableReceiptArea" style="padding: 28px;">
            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #eaf5ee; padding-bottom: 14px; margin-bottom: 18px;">
                <div>
                    <div style="font-size: 0.72rem; font-weight: 800; color: #2d6a4f; text-transform: uppercase; letter-spacing: 0.8px;">Kalavanta Edutech ERP</div>
                    <h3 style="font-size: 1.2rem; font-weight: 800; color: #183324; margin: 2px 0 0 0;">Official Fee Receipt</h3>
                </div>
                <span style="background: #eaf5ee; color: #1c4b32; font-size: 0.72rem; font-weight: 800; padding: 4px 10px; border-radius: 999px;">PAID ✓</span>
            </div>
            <div style="display: flex; flex-direction: column; gap: 10px; font-size: 0.86rem;">
                <div style="display: flex; justify-content: space-between;"><span style="color: #627467;">Transaction ID</span><strong id="recTxn" style="font-family: monospace; color: #183324;"></strong></div>
                <div style="display: flex; justify-content: space-between;"><span style="color: #627467;">Student Name</span><strong id="recStudent" style="color: #183324;"></strong></div>
                <div style="display: flex; justify-content: space-between;"><span style="color: #627467;">Roll Number</span><strong id="recRoll" style="color: #183324;"></strong></div>
                <div style="display: flex; justify-content: space-between;"><span style="color: #627467;">Fee Description</span><strong id="recTitle" style="color: #183324; text-align: right;"></strong></div>
                <div style="display: flex; justify-content: space-between;"><span style="color: #627467;">Method</span><strong id="recMethod" style="color: #183324;"></strong></div>
                <div style="display: flex; justify-content: space-between;"><span style="color: #627467;">Paid Date</span><strong id="recDate" style="color: #183324;"></strong></div>
                <hr style="border: none; border-top: 1px dashed #d5e0d5; margin: 6px 0;">
                <div style="display: flex; justify-content: space-between; font-size: 1.05rem;"><span style="font-weight: 700; color: #183324;">Amount Paid</span><strong id="recAmount" style="color: #1c4b32; font-weight: 800;"></strong></div>
            </div>
        </div>
        <div style="padding: 14px 28px 22px 28px; display: flex; justify-content: flex-end; gap: 10px; background: #fafcfa; border-top: 1px solid #edf2ed;">
            <button type="button" onclick="closeReceiptModal()" style="background: transparent; border: 1px solid #dbe5db; border-radius: 9999px; padding: 8px 18px; font-size: 0.82rem; font-weight: 600; color: #627467; cursor: pointer;">Close</button>
            <button type="button" onclick="window.print()" style="background: #1c4b32; color: #ffffff; border: none; border-radius: 9999px; padding: 8px 20px; font-size: 0.82rem; font-weight: 700; cursor: pointer;">Print Receipt</button>
        </div>
    </div>
</div>

<!-- Toast Feedback -->
<div id="feeToast" style="position: fixed; bottom: 30px; right: 30px; background: #1c4b32; color: #ffffff; padding: 14px 22px; border-radius: 14px; box-shadow: 0 10px 25px rgba(0,0,0,0.2); display: none; align-items: center; gap: 10px; z-index: 10000;">
    <span style="font-weight: 800; color: #86efac;">✓</span>
    <span id="feeToastMessage" style="font-size: 0.88rem; font-weight: 600;">Payment confirmed!</span>
</div>

<style>
.fee-filter-pill {
    background: #f1f5f2;
    color: #3b5343;
    border: none;
    border-radius: 9999px;
    padding: 8px 20px;
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
}
.fee-filter-pill.active {
    background: #1c4b32 !important;
    color: #ffffff !important;
    font-weight: 700;
}
.fee-pay-pill {
    background: #1c4b32;
    color: #ffffff;
    border: none;
    border-radius: 9999px;
    padding: 10px 22px;
    font-size: 0.85rem;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    transition: all 0.15s ease;
}
.fee-pay-pill:hover {
    background: #153926;
    transform: translateY(-1px);
}
.fee-row-card:hover {
    border-color: #d1e2d4 !important;
    box-shadow: 0 4px 14px rgba(28, 75, 50, 0.04);
}
</style>

<script>
const FEES_CSRF_TOKEN = <?= json_encode(\App\Core\Csrf::token()) ?>;
let currentFeeMax = 0;

function filterFees(filter, btn) {
    document.querySelectorAll('#feeFilterGroup .fee-filter-pill').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');

    document.querySelectorAll('.fee-row-card').forEach(card => {
        const st = card.getAttribute('data-status');
        card.style.display = (filter === 'all' || st === filter) ? 'flex' : 'none';
    });
}

function openPaymentModal(feeData) {
    currentFeeMax = parseFloat(feeData.balance || 0);
    document.getElementById('pmFeeId').value = feeData.id;
    document.getElementById('pmFeeTitle').textContent = feeData.title + ' (Due: ' + feeData.due_date + ')';
    document.getElementById('pmRemainingText').textContent = '₹' + currentFeeMax.toFixed(2);
    const amtInput = document.getElementById('pmAmountInput');
    amtInput.max = currentFeeMax.toFixed(2);
    amtInput.value = currentFeeMax.toFixed(2);
    document.getElementById('pmRefInput').value = '';
    document.getElementById('pmNotesInput').value = '';
    document.getElementById('paymentModalBackdrop').style.display = 'flex';
}

function closePaymentModal() {
    document.getElementById('paymentModalBackdrop').style.display = 'none';
}

function submitFeePayment(e) {
    e.preventDefault();
    const feeId = document.getElementById('pmFeeId').value;
    const amount = parseFloat(document.getElementById('pmAmountInput').value || 0);
    const method = document.getElementById('pmMethodSelect').value;
    const ref = (document.getElementById('pmRefInput').value || '').trim();
    const notes = (document.getElementById('pmNotesInput').value || '').trim();

    if (amount <= 0 || amount > currentFeeMax + 0.01) {
        alert('Please enter an amount between ₹1.00 and ₹' + currentFeeMax.toFixed(2));
        return;
    }

    const btn = document.getElementById('pmSubmitBtn');
    btn.disabled = true;
    btn.textContent = 'Submitting...';

    const formData = new FormData();
    formData.append('_csrf', FEES_CSRF_TOKEN);
    formData.append('fee_id', feeId);
    formData.append('amount', amount.toFixed(2));
    formData.append('method', method);
    formData.append('payment_ref', ref);
    formData.append('notes', notes);

    fetch('/student/fees/pay', {
        method: 'POST',
        headers: { 'Accept': 'application/json' },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = 'Submit for Verification &rarr;';
        if (!data.success) {
            alert(data.message || 'Submission failed.');
            return;
        }
        closePaymentModal();
        const toast = document.getElementById('feeToast');
        document.getElementById('feeToastMessage').textContent = data.message;
        toast.style.display = 'flex';
        setTimeout(() => { window.location.reload(); }, 1100);
    })
    .catch(() => {
        btn.disabled = false;
        btn.innerHTML = 'Submit for Verification &rarr;';
        alert('Network error submitting payment.');
    });
}

function openReceiptModal(rec) {
    document.getElementById('recTxn').textContent = rec.txn_ref;
    document.getElementById('recStudent').textContent = rec.student_name;
    document.getElementById('recRoll').textContent = rec.roll_no;
    document.getElementById('recTitle').textContent = rec.fee_title;
    document.getElementById('recMethod').textContent = rec.method;
    document.getElementById('recDate').textContent = rec.paid_at;
    document.getElementById('recAmount').textContent = '₹' + rec.amount;
    document.getElementById('receiptModalBackdrop').style.display = 'flex';
}

function closeReceiptModal() {
    document.getElementById('receiptModalBackdrop').style.display = 'none';
}

document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.querySelector('.search-pill-box input');
    if (searchInput) {
        searchInput.addEventListener('input', e => {
            const q = e.target.value.toLowerCase().trim();
            document.querySelectorAll('.fee-row-card').forEach(el => {
                el.style.display = (!q || (el.getAttribute('data-search') || '').includes(q)) ? 'flex' : 'none';
            });
            document.querySelectorAll('.payment-history-row').forEach(el => {
                el.style.display = (!q || (el.getAttribute('data-search') || '').includes(q)) ? '' : 'none';
            });
        });
    }
});
</script>
