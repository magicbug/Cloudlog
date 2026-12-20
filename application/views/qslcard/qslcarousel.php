<div id="qslCarouselIndicators" class="carousel slide" data-bs-ride="carousel">
    <ol class="carousel-indicators" id="qsl-carousel-indicators">
        <?php
        $i = 0;
        foreach ($qslimages as $image) {
            echo '<li data-bs-target="#qslCarouselIndicators" data-bs-slide-to="' . $i . '"';
            if ($i == 0) {
                echo 'class="active"';
            }
            $i++;
            echo '></li>';
        }
        ?>
    </ol>
    <div id="qsl-carousel-inner" class="carousel-inner">    
        <?php
            $i = 1;
            foreach ($qslimages as $image) {
                echo '<div class="text-center carousel-item carouselimageid_' . $image->id;
                if ($i == 1) {
                    echo ' active';
                }
                echo '">';
                $safe_name = safe_media_basename($image->filename);
                if ($safe_name === null) {
                    echo '</div>';
                    continue;
                }
                echo '<img class="img-fluid w-qsl" src="' . html_escape(base_url() . '/assets/qslcard/' . rawurlencode($safe_name)) .'" alt="QSL picture #'. $i++.'">';
                echo '</div>';
            }
        ?>
    </div>
    <a class="carousel-control-prev" href="#qslCarouselIndicators" role="button" data-bs-slide="prev">
        <span class="carousel-control-prev-icon" aria-hidden="true"></span>
        <span class="visually-hidden">Previous</span>
    </a>
    <a class="carousel-control-next" href="#qslCarouselIndicators" role="button" data-bs-slide="next">
        <span class="carousel-control-next-icon" aria-hidden="true"></span>
        <span class="visually-hidden">Next</span>
    </a>
</div>
