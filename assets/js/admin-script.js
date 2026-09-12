jQuery(document).ready(function ($) {

  var MAX_POLL_ATTEMPTS = 30;
  var i18n = (window.prodaiim_ajax && window.prodaiim_ajax.i18n) ? window.prodaiim_ajax.i18n : {};

  function escapeHtml(str) {
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(str || ''));
    return div.innerHTML;
  }

  // =========================================================================
  // 1. Single Image Upscale (Works for Media Library and Product Meta Box)
  // =========================================================================

  $(document).on('click', '.piu-upscale-btn', function (e) {
    e.preventDefault();

    var $btn = $(this);
    if ($btn.hasClass('disabled')) {
      return;
    }

    var $wrapper = $btn.closest('.piu-action-wrapper');
    runSingleUpscale($wrapper, null);
  });

  function runSingleUpscale($wrapper, callback) {
    var $btn = $wrapper.find('.piu-upscale-btn');
    var postId = $wrapper.data('id');
    var productId = $wrapper.data('product-id') || 0;

    // Determine scale and texture (per card or global fallback)
    var scale = $wrapper.find('.piu-scale').val();
    if (!scale && $('.piu-global-scale').length) {
      scale = $('.piu-global-scale').val();
    }
    scale = scale || 2;

    var texture = $wrapper.find('.piu-texture').val();
    if (!texture && $('.piu-global-texture').length) {
      texture = $('.piu-global-texture').val();
    }
    texture = texture || '';

    // Determine replacement mode:
    // In product edit screen: default to safe duplication if safe-mode is checked
    var replace = true;
    if ($wrapper.closest('.piu-product-metabox-wrap').length) {
      var isSafeMode = $('.piu-global-safe-mode').length ? $('.piu-global-safe-mode').is(':checked') : true;
      replace = !isSafeMode;
    }

    // Set as Primary flag
    var setAsPrimary = false;
    var $primaryCheck = $wrapper.find('.piu-set-primary-checkbox');
    if ($primaryCheck.length) {
      setAsPrimary = $primaryCheck.is(':checked');
    }

    var $feedback = $wrapper.find('.piu-feedback');

    $btn.addClass('disabled').text(i18n.requesting || 'Requesting...');
    $feedback.html(
      '<div class="piu-status-pill piu-status-processing"><svg class="piu-icon-sm piu-animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity="0.25"></circle><path fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg><span>' + escapeHtml(i18n.processing || 'Processing...') + '</span></div>' +
      '<div class="piu-feedback-eta">' + escapeHtml(i18n.eta || 'ETA: ~5s') + '</div>'
    );

    $.ajax({
      url: window.prodaiim_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'prodaiim_upscale_image',
        nonce: window.prodaiim_ajax.nonce,
        post_id: postId,
        product_id: productId,
        texture: texture,
        scale: scale,
        replace: replace,
        set_as_primary: setAsPrimary,
      },
      success: function (response) {
        if (response.success) {
          if (response.data.status === 'succeeded' && response.data.url) {
            markAsDone($wrapper, response.data);
            if (typeof callback === 'function') callback(true, response.data);
          } else if (response.data.status === 'processing' && response.data.id) {
            pollStatus(response.data.id, postId, productId, texture, scale, replace, setAsPrimary, $wrapper, 0, callback);
          } else {
            $feedback.html('<span class="piu-text-warn">' + escapeHtml(i18n.refresh || 'Processing started... please refresh later.') + '</span>');
            $btn.removeClass('disabled').text(i18n.upscale || 'Upscale');
            if (typeof callback === 'function') callback(false);
          }
        } else {
          $feedback.html('<span class="piu-text-danger">' + escapeHtml(response.data && response.data.message ? response.data.message : 'Error') + '</span>');
          $btn.removeClass('disabled').text(i18n.try_again || 'Try Again');
          if (typeof callback === 'function') callback(false);
        }
      },
      error: function () {
        $feedback.html('<span class="piu-text-danger">' + escapeHtml(i18n.req_failed || 'Request failed') + '</span>');
        $btn.removeClass('disabled').text(i18n.try_again || 'Try Again');
        if (typeof callback === 'function') callback(false);
      },
    });
  }

  function pollStatus(imageId, postId, productId, texture, scale, replace, setAsPrimary, $wrapper, attempt, callback) {
    var $feedback = $wrapper.find('.piu-feedback');
    var $btn = $wrapper.find('.piu-upscale-btn');

    if (attempt >= MAX_POLL_ATTEMPTS) {
      $feedback.html('<span class="piu-text-warn">' + escapeHtml(i18n.timeout || 'Still processing. Please refresh the page later.') + '</span>');
      $btn.removeClass('disabled').text(i18n.upscale || 'Upscale');
      if (typeof callback === 'function') callback(false);
      return;
    }

    setTimeout(function () {
      $.ajax({
        url: window.prodaiim_ajax.ajax_url,
        type: 'POST',
        data: {
          action: 'prodaiim_check_status',
          nonce: window.prodaiim_ajax.nonce,
          image_id: imageId,
          post_id: postId,
          product_id: productId,
          scale: scale,
          replace: replace,
          set_as_primary: setAsPrimary,
        },
        success: function (response) {
          if (response.success) {
            if (response.data.status === 'succeeded') {
              markAsDone($wrapper, response.data);
              if (typeof callback === 'function') callback(true, response.data);
            } else if (response.data.status === 'processing') {
              pollStatus(imageId, postId, productId, texture, scale, replace, setAsPrimary, $wrapper, attempt + 1, callback);
            } else {
              $feedback.html('<span class="piu-text-danger">' + escapeHtml(i18n.failed || 'Upscale Failed') + '</span>');
              $btn.removeClass('disabled').text(i18n.try_again || 'Try Again');
              if (typeof callback === 'function') callback(false);
            }
          } else {
            $feedback.html('<span class="piu-text-danger">' + escapeHtml(response.data && response.data.message ? response.data.message : 'Error') + '</span>');
            $btn.removeClass('disabled').text(i18n.try_again || 'Try Again');
            if (typeof callback === 'function') callback(false);
          }
        },
        error: function () {
          $feedback.html('<span class="piu-text-danger">' + escapeHtml(i18n.check_fail || 'Status check failed') + '</span>');
          $btn.removeClass('disabled').text(i18n.try_again || 'Try Again');
          if (typeof callback === 'function') callback(false);
        },
      });
    }, 3000);
  }

  function markAsDone($wrapper, data) {
    // Show success pill
    $wrapper.find('.piu-upscale-btn').hide();
    $wrapper.find('.piu-feedback').html(
      '<div class="piu-status-pill piu-status-done">' +
        '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>' +
        '<span>' + escapeHtml(i18n.upscaled || 'Upscaled') + '</span>' +
      '</div>'
    );

    if (!data) return;

    var newSrc = data.thumb_src || data.src || data.url;
    var fullSrc = data.src || data.url;

    // Check if inside Product Meta Box card
    var $card = $wrapper.closest('.piu-image-card');
    if ($card.length) {
      // Update preview thumbnail image
      if (newSrc) {
        $card.find('.piu-preview-img').attr('src', newSrc).removeAttr('srcset');
      }
      // Update full size link
      if (fullSrc) {
        $card.find('.piu-preview-link').attr('href', fullSrc);
      }
      // Update dimensions
      if (data.width && data.height) {
        $card.find('.piu-dim-val').text(data.width + ' × ' + data.height + ' px');
        if (data.width >= 1000 && data.height >= 1000) {
          $card.find('.piu-status-warn').remove();
        }
      }
      // Update file size
      if (data.filesize) {
        $card.find('.piu-size-val').text(data.filesize);
      }
      // Ensure "Upscaled" badge in card header
      if (!$card.find('.piu-card-badges .piu-status-done').length) {
        $card.find('.piu-card-badges').prepend(
          '<span class="piu-status-pill piu-status-done"><svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg><span>' + escapeHtml(i18n.upscaled || 'Upscaled') + '</span></span>'
        );
      }

      // If set as primary, visually update card and WooCommerce native featured image box
      if (data.is_primary) {
        $('.piu-image-card').removeClass('piu-card-primary');
        $('.piu-image-card .piu-badge-primary').removeClass('piu-badge-primary').addClass('piu-badge-gallery').text(i18n.gallery || 'Gallery Image');
        $('.piu-image-card .piu-set-primary-checkbox').prop('checked', false);

        $card.addClass('piu-card-primary');
        $card.find('.piu-badge').removeClass('piu-badge-gallery').addClass('piu-badge-primary').text(i18n.primary || 'Primary Image');
        $card.find('.piu-set-primary-checkbox').prop('checked', true);

        // Update native WooCommerce Featured Image box preview if on screen
        if ($('#set-post-thumbnail img').length && newSrc) {
          $('#set-post-thumbnail img').attr('src', newSrc).removeAttr('srcset');
        }
        if ($('#_thumbnail_id').length && data.target_id) {
          $('#_thumbnail_id').val(data.target_id);
        }
      }
    }

    // Update Media Library edit attachment previews if applicable
    if (fullSrc) {
      $('.wp_attachment_image img, #thumbnail-head-content img, .attachment-media-view img').each(function () {
        $(this).attr('src', fullSrc);
        $(this).removeAttr('srcset');
      });
    }

    if (data.width && data.height) {
      $('.misc-pub-dimensions strong, .attachment-info .dimensions').each(function () {
        $(this).text(data.width + ' by ' + data.height + ' pixels');
      });
      $('.attachment-info .file-size').each(function () {
        if (data.filesize) {
          $(this).html('<strong>File size:</strong> ' + escapeHtml(data.filesize));
        }
      });
    }
  }

  // =========================================================================
  // 2. Batch Selection & Bulk Upscale in Product Meta Box
  // =========================================================================

  function updateSelectedCount() {
    var totalCards = $('.piu-card-checkbox').length;
    var checkedCount = $('.piu-card-checkbox:checked').length;

    $('.piu-selected-count').text(checkedCount);

    if (checkedCount > 0) {
      $('.piu-bulk-upscale-btn').removeAttr('disabled').removeClass('disabled');
    } else {
      $('.piu-bulk-upscale-btn').attr('disabled', 'disabled').addClass('disabled');
    }

    // Update select-all checkbox state
    var $selectAll = $('.piu-select-all-checkbox');
    if (totalCards > 0 && checkedCount === totalCards) {
      $selectAll.prop('checked', true).prop('indeterminate', false);
    } else if (checkedCount > 0 && checkedCount < totalCards) {
      $selectAll.prop('checked', false).prop('indeterminate', true);
    } else {
      $selectAll.prop('checked', false).prop('indeterminate', false);
    }
  }

  // Individual card selection toggle
  $(document).on('change', '.piu-card-checkbox', function () {
    var $checkbox = $(this);
    var $card = $checkbox.closest('.piu-image-card');

    if ($checkbox.is(':checked')) {
      $card.addClass('piu-card-selected');
    } else {
      $card.removeClass('piu-card-selected');
    }

    updateSelectedCount();
  });

  // Select all checkbox toggle
  $(document).on('change', '.piu-select-all-checkbox', function () {
    var isChecked = $(this).is(':checked');

    $('.piu-card-checkbox').prop('checked', isChecked).each(function () {
      var $card = $(this).closest('.piu-image-card');
      if (isChecked) {
        $card.addClass('piu-card-selected');
      } else {
        $card.removeClass('piu-card-selected');
      }
    });

    updateSelectedCount();
  });

  // Bulk upscale execution
  $(document).on('click', '.piu-bulk-upscale-btn', function (e) {
    e.preventDefault();

    var $checked = $('.piu-card-checkbox:checked');
    if (!$checked.length) {
      alert(i18n.select_at_least || 'Please select at least one image to upscale.');
      return;
    }

    var $btn = $(this);
    $btn.attr('disabled', 'disabled').addClass('disabled');
    $('.piu-upscale-btn').attr('disabled', 'disabled').addClass('disabled');

    var $progressWrap = $('.piu-bulk-progress-wrap');
    var $progressFill = $('.piu-bulk-progress-fill');
    var $progressText = $('.piu-bulk-progress-text');

    $progressWrap.slideDown(200);
    $progressFill.css('width', '5%');
    $progressText.text('Preparing batch...');

    var queue = [];
    $checked.each(function () {
      var $card = $(this).closest('.piu-image-card');
      var $wrapper = $card.find('.piu-action-wrapper');
      if ($wrapper.length) {
        queue.push($wrapper);
      }
    });

    var total = queue.length;
    var currentIndex = 0;
    var successCount = 0;

    function processNext() {
      if (currentIndex >= total) {
        // Complete
        $progressFill.css('width', '100%');
        $progressText.html('<strong>' + escapeHtml(i18n.batch_completed || 'Batch upscale completed!') + '</strong> (' + successCount + '/' + total + ' succeeded)');
        $btn.removeAttr('disabled').removeClass('disabled');
        $('.piu-upscale-btn').removeAttr('disabled').removeClass('disabled');
        $('.piu-card-checkbox').prop('checked', false);
        $('.piu-image-card').removeClass('piu-card-selected');
        updateSelectedCount();

        setTimeout(function () {
          $progressWrap.slideUp(400);
        }, 6000);
        return;
      }

      var $currentWrapper = queue[currentIndex];
      var progressPercent = Math.round((currentIndex / total) * 100);
      $progressFill.css('width', Math.max(progressPercent, 10) + '%');
      $progressText.text('Processing image ' + (currentIndex + 1) + ' of ' + total + '...');

      runSingleUpscale($currentWrapper, function (success) {
        if (success) successCount++;
        currentIndex++;
        processNext();
      });
    }

    processNext();
  });

});
