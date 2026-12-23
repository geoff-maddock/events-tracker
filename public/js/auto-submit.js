(function($) {

    $.fn.autoSubmit = function() {

        this.on('change', function() {
            var form = this.closest('form');
            // not submit(), which goes past the page changes without a reload (#2607)
            form.get(0).requestSubmit();
        });

        return this;
    }

}(jQuery));