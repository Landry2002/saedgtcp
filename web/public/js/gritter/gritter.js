gritter = {
    show: function(message, status, errors, time) {
        var arg = "";
        if (errors != undefined) {
            $.each(errors,function (key,error) {
                arg += "<br/>";
                if (error.variables != null && error.variables.property != null) {
                    arg += error.variables.property + ': ';
                }
                arg += error.message;
            });
        }

        if(arg != "") {
            message += "<br/>" + arg;
        }

        var class_name = "gritter-danger";
        if (status) {
            class_name = "gritter-primary";
        }

        var time_alive = '';
        if (time) {
            time_alive = time;
        }

        $.gritter.add({
            text: message,
            class_name: class_name,
            time: time_alive
        });
    }
}
