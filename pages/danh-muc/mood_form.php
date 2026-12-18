<?php
$moodHeading = $moodHeading ?? 'h2';
$vibeExamples = [
    'Từ yếu lên mạnh' => 'Tìm truyện kiểu main bá đạo giấu nghề, từ yếu lên mạnh giống Solo Leveling',
    'Nhẹ nhàng, chữa lành' => 'Muốn đọc bộ nào nhẹ nhàng, chữa lành để đọc buổi tối không bị drama',
    'Học đường siêu nhiên' => 'Truyện học đường hài hước nhưng có yếu tố siêu nhiên',
];
?>
<section id="mood-finder" class="bg-white rounded-3 p-3 p-md-4 mb-4" aria-labelledby="mood-finder-title">
    <<?= $moodHeading ?> id="mood-finder-title" class="h5 mb-2"><i class="fa-solid fa-wand-magic-sparkles text-primary me-2" aria-hidden="true"></i>Tìm truyện theo cảm xúc</<?= $moodHeading ?>>
    <form class="row g-2 align-items-end" method="get" action="index.php#mood-finder" role="search" aria-labelledby="mood-finder-title">
        <div class="col">
            <label class="form-label" for="mood-query">Bạn muốn đọc truyện như thế nào?</label>
            <input class="form-control" type="search" id="mood-query" name="vibe" maxlength="300" required value="<?= $escape($vibe) ?>">
        </div>
        <div class="col-auto"><button type="submit" class="btn btn-primary">Tìm truyện hợp gu</button></div>
    </form>
    <div class="d-flex flex-wrap gap-2 mt-3" aria-label="Mô tả mẫu">
        <?php foreach ($vibeExamples as $label => $example): ?>
            <a class="btn btn-sm btn-outline-primary" href="<?= $escape('index.php?' . http_build_query(['vibe' => $example]) . '#mood-finder') ?>"><?= $escape($label) ?></a>
        <?php endforeach; ?>
    </div>
</section>
