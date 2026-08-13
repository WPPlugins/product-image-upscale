jQuery(document).ready(function ($) {

  var MAX_POLL_ATTEMPTS = 30;
  var i18n = (prodaiim_ajax && prodaiim_ajax.i18n) ? prodaiim_ajax.i18n : {};

  function escapeHtml(str) {
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(str));
    return div.innerHTML;
  }

  $(document).on('click', '.piu-upscale-btn', function (e) {
    e.preventDefault();

    var $btn = $(this);
    var $wrapper = $btn.closest('.piu-action-wrapper');
    var postId = $wrapper.data('id');
    var texture = $wrapper.find('.piu-texture').val();
    var scale = $wrapper.find('.piu-scale').val();
    var replace = true;
    var $feedback = $wrapper.find('.piu-feedback');

    $btn.addClass('disabled').text(i18n.requesting || 'Requesting...');
    $feedback.html(
      '<div class="piu-status-pill piu-status-processing"><span>' + escapeHtml(i18n.processing || 'Processing...') + '</span></div>' +
      '<div style="font-size:10px;color:#9ca3af;margin-top:4px;">' + escapeHtml(i18n.eta || 'ETA: ~5s') + '</div>'
    );

    $.ajax({
      url: prodaiim_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'prodaiim_upscale_image',
        nonce: prodaiim_ajax.nonce,
        post_id: postId,
        texture: texture,
        scale: scale,
        replace: replace,
      },
      success: function (response) {
        if (response.success) {
          if (response.data.status === 'succeeded' && response.data.url) {
            markAsDone($wrapper, response.data);
          } else if (
            response.data.status === 'processing' &&
            response.data.id
          ) {
            pollStatus(response.data.id, postId, texture, replace, $wrapper, 0);
          } else {
            $feedback.html(
              '<span style="color:orange">' + escapeHtml(i18n.refresh || 'Processing started... please refresh later.') + '</span>'
            );
          }
        } else {
          $feedback.html(
            '<span style="color:red">' + escapeHtml(response.data.message) + '</span>'
          );
          $btn.removeClass('disabled').text(i18n.upscale || 'Upscale');
        }
      },
      error: function () {
        $feedback.html('<span style="color:red">' + escapeHtml(i18n.req_failed || 'Request failed') + '</span>');
        $btn.removeClass('disabled').text(i18n.upscale || 'Upscale');
      },
    });
  });

  function pollStatus(imageId, postId, texture, replace, $wrapper, attempt) {
    var $feedback = $wrapper.find('.piu-feedback');

    if (attempt >= MAX_POLL_ATTEMPTS) {
      $feedback.html('<span style="color:orange">' + escapeHtml(i18n.timeout || 'Still processing. Please refresh the page later to check status.') + '</span>');
      $wrapper.find('.piu-upscale-btn').removeClass('disabled').text(i18n.upscale || 'Upscale');
      return;
    }

    setTimeout(function () {
      $.ajax({
        url: prodaiim_ajax.ajax_url,
        type: 'POST',
        data: {
          action: 'prodaiim_check_status',
          nonce: prodaiim_ajax.nonce,
          image_id: imageId,
          post_id: postId,
          replace: replace,
        },
        success: function (response) {
          if (response.success) {
            if (response.data.status === 'succeeded') {
              markAsDone($wrapper, response.data);
            } else if (response.data.status === 'processing') {
              pollStatus(imageId, postId, texture, replace, $wrapper, attempt + 1);
            } else {
              $feedback.html('<span style="color:red">' + escapeHtml(i18n.failed || 'Upscale Failed') + '</span>');
              $wrapper
                .find('.piu-upscale-btn')
                .removeClass('disabled')
                .text(i18n.try_again || 'Try Again');
            }
          } else {
            $feedback.html(
              '<span style="color:red">' + escapeHtml(response.data.message) + '</span>'
            );
          }
        },
        error: function () {
          $feedback.html('<span style="color:red">' + escapeHtml(i18n.check_fail || 'Status check failed') + '</span>');
        },
      });
    }, 3000);
  }

  function markAsDone($wrapper, data) {
    $wrapper.html(
      '<div class="piu-status-pill piu-status-done">' +
        '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>' +
        '<span>' + escapeHtml(i18n.upscaled || 'Upscaled') + '</span>' +
      '</div>'
    );

    if (!data) return;

    // Refresh image preview on the edit attachment page.
    var newSrc = data.src || data.url;
    if (newSrc) {
      // Update all matching image previews on the page.
      $('.wp_attachment_image img, #thumbnail-head-content img, .attachment-media-view img').each(function () {
        $(this).attr('src', newSrc);
        $(this).removeAttr('srcset');
      });
    }

    // Update file details if visible (edit attachment page).
    if (data.width && data.height) {
      $('.misc-pub-dimensions strong, .attachment-info .dimensions').each(function () {
        $(this).text(data.width + ' by ' + data.height + ' pixels');
      });
      // Also update the dimension text in the media details.
      $('.attachment-info .file-size').each(function () {
        if (data.filesize) {
          $(this).html('<strong>File size:</strong> ' + escapeHtml(data.filesize));
        }
      });
    }
  }
});
