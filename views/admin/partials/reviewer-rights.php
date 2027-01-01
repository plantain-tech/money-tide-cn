<fieldset><legend>可以做什么</legend>
    <div class="rv-rights">
        <label><input type="radio" name="can_publish" value="0"<?= $canPublish ? '' : ' checked' ?>><span><strong>只提意见</strong>可以改文字、写意见。文章还是由你批准发布。</span></label>
        <label><input type="radio" name="can_publish" value="1"<?= $canPublish ? ' checked' : '' ?>><span><strong>可以直接发布</strong>读完后可以替你批准或退回文章。离开很久时选这个，网站才会继续更新。</span></label>
    </div>
</fieldset>
