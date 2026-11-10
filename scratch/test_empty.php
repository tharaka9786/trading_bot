<?php
$indexPath = __DIR__ . '/../index.php';
$content = file_get_contents($indexPath);

$needle_empty_cards = '                <?php if (empty($signals)): ?>' . "\r\n" .
'                    <div id="empty-cards-placeholder" class="empty-signals-box">' . "\r\n" .
'                        <div style="font-size: 16px; margin-bottom: 8px;">No signals matching the selected criteria.</div>' . "\r\n" .
'                        <button type="button" class="btn btn-scan btn-run-scan-trigger" onclick="document.getElementById(\'btn-run-scan\')?.click();">&#x26A1; Click to Scan Market Now</button>' . "\r\n" .
'                    </div>' . "\r\n" .
'                <?php else: ?>' . "\r\n" .
'                    <?php foreach ($signals as $idx => $s): ?>' . "\r\n" .
'                        <?php echo renderSignalCardHtml($s, $idx); ?>' . "\r\n" .
'                    <?php endforeach; ?>' . "\r\n" .
'                <?php endif; ?>';

$needle_empty_rows = '                        <?php if (empty($signals)): ?>' . "\r\n" .
'                            <tr id="empty-signals-row">' . "\r\n" .
'                                <td colspan="6" style="text-align: center; padding: 40px 20px; color: #8b949e;">' . "\r\n" .
'                                    <div style="font-size: 16px; margin-bottom: 8px;">No signals matching the selected criteria.</div>' . "\r\n" .
'                                    <button type="button" class="btn btn-scan btn-run-scan-trigger" onclick="document.getElementById(\'btn-run-scan\')?.click();">&#x26A1; Click to Scan Market Now</button>' . "\r\n" .
'                                </td>' . "\r\n" .
'                            </tr>' . "\r\n" .
'                        <?php else: ?>' . "\r\n" .
'                            <?php foreach ($signals as $idx => $s): ?>' . "\r\n" .
'                                <?php echo renderCompactTableRowHtml($s, $idx); ?>' . "\r\n" .
'                            <?php endforeach; ?>' . "\r\n" .
'                        <?php endif; ?>';

echo "Empty cards: " . (strpos($content, $needle_empty_cards) !== false ? "FOUND" : "NOT FOUND") . "\n";
echo "Empty rows: " . (strpos($content, $needle_empty_rows) !== false ? "FOUND" : "NOT FOUND") . "\n";

