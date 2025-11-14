(function($){
  let token = null;
  let mode = 'normal';
  let updateSKU = true;
  let updateID  = false;
  let header = [];

  function goto(step){
    $('.imex-step').removeClass('active').filter('[data-step="'+step+'"]').addClass('active');
    $('.imex-pane').removeClass('active').filter('[data-step="'+step+'"]').addClass('active');
    const percent = (step-1)/3*100; // 1..4
    $('.imex-progress > span').css('width', percent+'%');
  }

  $(document).on('click','.imex-next', function(e){ e.preventDefault(); goto($(this).data('next')); });
  $(document).on('click','.imex-prev', function(e){ e.preventDefault(); goto($(this).data('prev')); });

  // đồng bộ mode giữa step1 và step2
  $('input[name="imex_mode"]').on('change', function(){
    $('#imex-mode').val($(this).val());
  });
  $('#imex-mode').on('change', function(){
    $('input[name="imex_mode"][value="'+$(this).val()+'"]').prop('checked', true);
  });

  // STEP 2: Prepare
  $('#imex-prepare').on('click', function(e){
    e.preventDefault();
    const f = $('#imex-file')[0].files[0];
    if (!f){ alert('Chưa chọn file'); return; }
    mode = $('#imex-mode').val();
    updateSKU = $('#imex-update-sku').is(':checked');
    updateID  = $('#imex-update-id').is(':checked');

    const fd = new FormData();
    fd.append('action','my_imex_prepare');
    fd.append('_ajax_nonce', IMEX_WIZ.nonce);
    fd.append('mode',mode);
    fd.append('csv', f);

    $('#imex-prepare').prop('disabled', true).text('Đang chuẩn bị...');
    $.ajax({
      url: IMEX_WIZ.ajax, method:'POST', data: fd, processData:false, contentType:false
    }).done(function(resp){
      $('#imex-prepare').prop('disabled', false).text('Chuẩn bị');
      if (!resp || !resp.success){ alert(resp && resp.data ? resp.data : 'Lỗi chuẩn bị'); return; }
      token = resp.data.token;
      header = resp.data.header || [];
      // render mapping
      const targets = {
        '': '— Do not import —',
        'ID':'ID',
        'Name':'Title / Name',
        'SKU':'SKU',
        'Regular price':'Regular price',
        'Sale price':'Sale price',
        'Stock':'Stock',
        'Description':'Description',
        'Short description':'Short description',
        'Categories':'Categories (names, comma)',
        'Tags':'Tags (names, comma)',
        'Images':'Images (URLs or media/...)'
      };
      let html = '<table class="widefat striped"><thead><tr><th>CSV Column</th><th>Import as</th></tr></thead><tbody>';
      header.forEach(col=>{
        html += '<tr><td>'+col.replace(/</g,'&lt;')+'</td><td><select class="imex-map" data-col="'+col+'">';
        Object.keys(targets).forEach(k=>{
          const selected = (k===col) ? ' selected' : '';
          html += '<option value="'+k+'"'+selected+'>'+targets[k]+'</option>';
        });
        html += '</select></td></tr>';
      });
      html += '</tbody></table>';
      $('#imex-mapping').html(html);
      goto(3);
    }).fail(function(){
      $('#imex-prepare').prop('disabled', false).text('Chuẩn bị');
      alert('Không thể gửi yêu cầu.');
    });
  });

  // STEP 3: Run
  $('#imex-run').on('click', function(e){
    e.preventDefault();
    if (!token){ alert('Thiếu token. Hãy chạy lại bước Chuẩn bị.'); return; }
    const map = {};
    $('.imex-map').each(function(){ map[$(this).data('col')] = $(this).val(); });

    $('#imex-run').prop('disabled', true).text('Đang import...');
    $('#imex-log').text('Đang import...\n');
    goto(4);

    $.ajax({
      url: IMEX_WIZ.ajax,
      method:'POST',
      data: {
        action: 'my_imex_run',
        _ajax_nonce: IMEX_WIZ.nonce,
        token: token,
        mode: mode,
        map: map,
        update_by_sku: updateSKU ? 1 : 0,
        update_by_id:  updateID  ? 1 : 0
      }
    }).done(function(resp){
      $('#imex-run').prop('disabled', false).text('Import');
      if (!resp || !resp.success){
        $('#imex-log').append((resp && resp.data ? resp.data : 'Import error')+'\n');
        return;
      }
      const data = resp.data;
      $('#imex-log').append('Done. OK='+data.ok+' ERR='+data.err+'\n');
      if (data.log_url){
        $('#imex-log-link').html('<a class="button" href="'+data.log_url+'" target="_blank">Tải log</a>');
      }
      $('.imex-progress > span').css('width','100%');
    }).fail(function(){
      $('#imex-run').prop('disabled', false).text('Import');
      $('#imex-log').append('Không thể gửi yêu cầu.\n');
    });
  });

})(jQuery);
