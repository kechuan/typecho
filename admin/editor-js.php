<?php if(!defined('__TYPECHO_ADMIN__')) exit; ?>
<?php
$content = !empty($post) ? $post : $page;
$_fileStorageFallback = 'https://file.kechuan.dpdns.org';
$_fileStorageUrl = $_fileStorageFallback;
$_siteHost = strtolower((string)(parse_url((string)$options->siteUrl, PHP_URL_HOST) ?? ''));
if (
    $_siteHost !== ''
    && preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/', $_siteHost)
    && !preg_match('/^\d+(?:\.\d+){3}$/', $_siteHost)
    && !preg_match('/(?:^|\.)altare\.global$/', $_siteHost)
) {
    $_baseHost = preg_replace('/^(?:blog|www)\./', '', $_siteHost);
    $_fileStorageUrl = (strpos($_baseHost, 'file.') === 0)
        ? ('https://' . $_baseHost)
        : ('https://file.' . $_baseHost);
}
$_fileStorageHref = htmlspecialchars($_fileStorageUrl, ENT_QUOTES, 'UTF-8');
?>
<script>
(function () {
    $('#text').on('change', function (e) {
        e.preventDefault();
        e.stopPropagation();
    }).on('input', function () {
        $(this).parents('form').trigger('write');
    });
})();
</script>
<?php if (!$options->markdown): ?>
<script>
(function () {
    const textarea = $('#text');

    // 原始的插入图片和文件
    Typecho.insertFileToEditor = function (file, url, isImage) {
        const sel = textarea.getSelection(),
            html = isImage ? '<img src="' + url + '" alt="' + file + '" />'
                : '<a href="' + url + '">' + file + '</a>',
            offset = (sel ? sel.start : 0) + html.length;

        textarea.replaceSelection(html);
        textarea.setSelection(offset, offset);
    };
})();
</script>
<?php else: ?>
<script src="<?php $options->adminStaticUrl('js', 'hyperdown.js'); ?>"></script>
<script src="<?php $options->adminStaticUrl('js', 'pagedown.js'); ?>"></script>
<script src="<?php $options->adminStaticUrl('js', 'purify.js'); ?>"></script>
<script>
$(document).ready(function () {
    const textarea = $('#text'),
        toolbar = $('<div class="editor" id="wmd-button-bar" />').insertBefore(textarea.parent()),
        preview = $('<div id="wmd-preview" class="wmd-hidetab" />').insertAfter('.editor');
    let isFullScreen = false;

    const options = {}, isMarkdown = <?php echo json_encode(!$content->have() || $content->isMarkdown); ?>;

    options.strings = {
        bold: '<?php _e('加粗'); ?> <strong> Ctrl+B',
        boldexample: '<?php _e('加粗文字'); ?>',
            
        italic: '<?php _e('斜体'); ?> <em> Ctrl+I',
        italicexample: '<?php _e('斜体文字'); ?>',

        link: '<?php _e('链接'); ?> <a> Ctrl+L',
        linkdescription: '<?php _e('请输入链接描述'); ?>',

        quote:  '<?php _e('引用'); ?> <blockquote> Ctrl+Q',
        quoteexample: '<?php _e('引用文字'); ?>',

        code: '<?php _e('代码'); ?> <pre><code> Ctrl+K',
        codeexample: '<?php _e('请输入代码'); ?>',

        image: '<?php _e('图片'); ?> <img> Ctrl+G',
        imagedescription: '<?php _e('请输入图片描述'); ?>',

        olist: '<?php _e('数字列表'); ?> <ol> Ctrl+O',
        ulist: '<?php _e('普通列表'); ?> <ul> Ctrl+U',
        litem: '<?php _e('列表项目'); ?>',

        heading: '<?php _e('标题'); ?> <h1>/<h2> Ctrl+H',
        headingexample: '<?php _e('标题文字'); ?>',

        hr: '<?php _e('分割线'); ?> <hr> Ctrl+R',
        more: '<?php _e('摘要分割线'); ?> <!--more--> Ctrl+M',

        undo: '<?php _e('撤销'); ?> - Ctrl+Z',
        redo: '<?php _e('重做'); ?> - Ctrl+Y',
        redomac: '<?php _e('重做'); ?> - Ctrl+Shift+Z',

        fullscreen: '<?php _e('全屏'); ?> - Ctrl+J',
        exitFullscreen: '<?php _e('退出全屏'); ?> - Ctrl+E',
        fullscreenUnsupport: '<?php _e('此浏览器不支持全屏操作'); ?>',

        imagedialog: '<p><b><?php _e('插入图片'); ?></b></p><p><?php _e('请在下方的输入框内输入要插入的远程图片地址'); ?></p><p><?php _e('您也可以使用附件功能插入上传的本地图片'); ?></p>',
        linkdialog: '<p><b><?php _e('插入链接'); ?></b></p><p><?php _e('请在下方的输入框内输入要插入的链接地址'); ?></p>',

        ok: '<?php _e('确定'); ?>',
        cancel: '<?php _e('取消'); ?>',

        help: '<?php _e('Markdown语法帮助'); ?>'
    };

    const converter = new HyperDown(),
        editor = new Markdown.Editor(converter, '', options);

    // 自动跟随
    converter.enableHtml(true);
    converter.enableLine(true);
    const reloadScroll = scrollableEditor(textarea, preview);

    // 修正白名单
    converter.hook('makeHtml', function (html) {
        html = html.replace('<p><!--more--></p>', '<!--more-->');
        
        if (html.indexOf('<!--more-->') > 0) {
            var parts = html.split(/\s*<\!\-\-more\-\->\s*/),
                summary = parts.shift(),
                details = parts.join('');

            html = '<div class="summary">' + summary + '</div>'
                + '<div class="details">' + details + '</div>';
        }

        // 替换block
        html = html.replace(/<(iframe|embed)\s+([^>]*)>/ig, function (all, tag, src) {
            if (src[src.length - 1] === '/') {
                src = src.substring(0, src.length - 1);
            }

            return '<div class="embed"><strong>'
                + tag + '</strong> : ' + $.trim(src) + '</div>';
        });

        return DOMPurify.sanitize(html, {USE_PROFILES: {html: true}});
    });

    editor.hooks.chain('onPreviewRefresh', function () {
        const images = $('img', preview);
        let count = images.length;

        if (count === 0) {
            reloadScroll(true);
        } else {
            images.bind('load error', function () {
                count --;

                if (count === 0) {
                    reloadScroll(true);
                }
            });
        }
    });

    <?php \Typecho\Plugin::factory('admin/editor-js.php')->call('markdownEditor', $content); ?>

    let th = textarea.height(), ph = preview.height();
    const uploadBtn = $('<button type="button" id="btn-fullscreen-upload" class="btn btn-link">'
            + '<i class="i-upload"><?php _e('附件'); ?></i></button>')
            .prependTo('.submit .right')
            .click(function() {
                $('a', $('.typecho-option-tabs li').not('.active')).trigger('click');
                return false;
            });

    $('.typecho-option-tabs li').click(function () {
        uploadBtn.find('i').toggleClass('i-upload-active',
            $('#tab-files-btn', this).length > 0);
    });

    editor.hooks.chain('enterFakeFullScreen', function () {
        th = textarea.height();
        ph = preview.height();
        $(document.body).addClass('fullscreen');
        const h = $(window).height() - toolbar.outerHeight();
        
        textarea.css('height', h);
        preview.css('height', h);
        isFullScreen = true;
    });

    editor.hooks.chain('enterFullScreen', function () {
        $(document.body).addClass('fullscreen');
        
        const h = window.screen.height - toolbar.outerHeight();
        textarea.css('height', h);
        preview.css('height', h);
        isFullScreen = true;
    });

    editor.hooks.chain('exitFullScreen', function () {
        $(document.body).removeClass('fullscreen');
        textarea.height(th);
        preview.height(ph);
        isFullScreen = false;
    });


    // 自定义「插入图片」弹窗：支持直接挑选 /mnt/filebroswer/blog-pictures 中的图片，也支持远程 URL
    editor.hooks.set('insertImageDialog', function (callback) {
        const bg = $('.wmd-prompt-background');
        const dialog = $(
            '<div class="wmd-prompt-dialog" style="position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);z-index:1001;width:min(540px,92vw);max-height:85vh;display:flex;flex-direction:column;padding:18px 20px;box-sizing:border-box;">'
            + '<div style="margin-bottom:8px;">'
            + '<p style="margin:0 0 6px;"><b>插入图片</b></p>'
            + '<p style="margin:0 0 4px;font-size:12px;opacity:.85;">可输入远程图片地址或 <code>/blog-pictures/文件名.png</code>，也可直接点击下方文件存储 <code>blog-pictures</code> 中的图片填入。</p>'
            + '<p style="margin:0;font-size:12px;opacity:.75;">* 右侧「附件」上传的图片也会自动保存到 <code>/mnt/filebroswer/blog-pictures/</code>。</p>'
            + '</div>'
            + '<form style="margin:0 0 10px;">'
            + '<input type="text" class="text w-100" value="/blog-pictures/" placeholder="https://... 或 /blog-pictures/xxx.png" style="width:100%;box-sizing:border-box;margin-bottom:10px;">'
            + '<div style="display:flex;gap:8px;align-items:center;">'
            + '<button type="submit" class="btn primary">确定</button>'
            + '<button type="button" class="btn bp-cancel">取消</button>'
            + '<a href="<?php echo $_fileStorageHref; ?>" target="_blank" rel="noopener noreferrer" style="margin-left:auto;font-size:12px;">打开文件存储 ↗</a>'
            + '</div>'
            + '</form>'
            + '<div class="bp-list" style="overflow-y:auto;max-height:260px;border-top:1px solid rgba(128,128,128,.25);padding-top:10px;display:grid;grid-template-columns:repeat(auto-fill,minmax(145px,1fr));gap:8px;">'
            + '<div style="font-size:12px;opacity:.7;grid-column:1/-1;">正在加载 blog-pictures ...</div>'
            + '</div>'
            + '</div>'
        ).appendTo(document.body);

        const input = dialog.find('input[type="text"]');
        const list = dialog.find('.bp-list');
        let closed = false;

        function close(val) {
            if (closed) return;
            closed = true;
            $(document).off('keydown.bpimg');
            dialog.remove();
            bg.off('click.bpimg');
            callback(val);
        }

        dialog.find('form').on('submit', function (e) {
            e.preventDefault();
            const val = $.trim(input.val());
            close(val && val !== '/blog-pictures/' && val !== 'https://' ? val : null);
        });
        dialog.find('.bp-cancel').on('click', function () { close(null); });
        bg.on('click.bpimg', function () { close(null); });
        $(document).on('keydown.bpimg', function (e) {
            if (e.key === 'Escape') close(null);
        });

        input.focus();
        input[0].select();

        $.getJSON('blog-pictures-api.php').done(function (res) {
            list.empty();
            if (!res || !res.ok || !res.items || !res.items.length) {
                list.append('<div style="font-size:12px;opacity:.7;grid-column:1/-1;">blog-pictures 文件夹暂无图片</div>');
                return;
            }
            res.items.forEach(function (item) {
                const card = $('<div title="单击填入，双击直接插入" style="cursor:pointer;border:1px solid rgba(128,128,128,.3);border-radius:6px;padding:6px;display:flex;flex-direction:column;gap:4px;"></div>');
                const img = $('<img loading="lazy" style="width:100%;height:76px;object-fit:cover;border-radius:4px;background:rgba(128,128,128,.1);">').attr('src', item.url).attr('alt', item.name);
                const label = $('<div style="font-size:11px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"></div>').text(item.name);
                card.append(img, label);
                card.on('click', function () {
                    input.val(item.url).focus();
                    list.children().css('border-color', 'rgba(128,128,128,.3)');
                    card.css('border-color', '#467b96');
                });
                card.on('dblclick', function () {
                    close(item.url);
                });
                list.append(card);
            });
        }).fail(function () {
            list.html('<div style="font-size:12px;opacity:.7;grid-column:1/-1;">加载列表失败，可手动输入 /blog-pictures/文件名.png</div>');
        });

        return true;
    });

    editor.hooks.chain('commandExecuted', function () {
        textarea.trigger('input');
    });

    editor.hooks.chain('save', function () {
        Typecho.savePost();
    });

    function initMarkdown() {
        editor.run();

        const imageButton = $('#wmd-image-button'),
            linkButton = $('#wmd-link-button');

        Typecho.insertFileToEditor = function (file, url, isImage) {
            const button = isImage ? imageButton : linkButton;

            options.strings[isImage ? 'imagename' : 'linkname'] = file;
            button.trigger('click');

            let checkDialog = setInterval(function () {
                if ($('.wmd-prompt-dialog').length > 0) {
                    $('.wmd-prompt-dialog input').val(url).select();
                    clearInterval(checkDialog);
                    checkDialog = null;
                }
            }, 10);
        };

        Typecho.uploadComplete = function (attachment) {
            Typecho.insertFileToEditor(attachment.title, attachment.url, attachment.isImage);
        };

        // 编辑预览切换
        const edittab = $('.editor').append('<div class="wmd-edittab"><a href="#wmd-editarea" class="active"><?php _e('撰写'); ?></a><a href="#wmd-preview"><?php _e('预览'); ?></a></div>'),
            editarea = $(textarea.parent()).attr("id", "wmd-editarea");

        $(".wmd-edittab a").click(function() {
            $(".wmd-edittab a").removeClass('active');
            $(this).addClass("active");
            $("#wmd-editarea, #wmd-preview").addClass("wmd-hidetab");
        
            const selected_tab = $(this).attr("href"),
                selected_el = $(selected_tab).removeClass("wmd-hidetab");

            // 预览时隐藏编辑器按钮
            if (selected_tab === "#wmd-preview") {
                $("#wmd-button-row").addClass("wmd-visualhide");
            } else {
                $("#wmd-button-row").removeClass("wmd-visualhide");
            }

            // 预览和编辑窗口高度一致
            $("#wmd-preview").outerHeight($("#wmd-editarea").innerHeight());

            return false;
        });

        // 剪贴板复制图片
        textarea.bind('paste', function (e) {
            const items = (e.clipboardData || e.originalEvent.clipboardData).items;

            for (const item of items) {
                if (item.kind === 'file') {
                    const file = item.getAsFile();

                    if (file.size > 0) {
                        if (!file.name) {
                            file.name = (new Date()).toISOString().replace(/\..+$/, '')
                                + '.' + file.type.split('/').pop();
                        }

                        Typecho.uploadFile(file);
                    }
                }
            }
        });
    }

    if (isMarkdown) {
        initMarkdown();
    } else {
        const notice = $('<div class="message notice"><?php _e('这篇文章不是由Markdown语法创建的, 继续使用Markdown编辑它吗?'); ?> '
            + '<button class="btn btn-xs primary yes"><?php _e('是'); ?></button> ' 
            + '<button class="btn btn-xs no"><?php _e('否'); ?></button></div>')
            .hide().insertBefore(textarea).slideDown();

        $('.yes', notice).click(function () {
            notice.remove();
            $('<input type="hidden" name="markdown" value="1" />').appendTo('.submit');
            initMarkdown();
        });

        $('.no', notice).click(function () {
            notice.remove();
        });
    }
});
</script>
<?php endif; ?>

