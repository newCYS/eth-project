#define _GNU_SOURCE
#include <stdio.h>
#include <stdlib.h>
#include <unistd.h>

/*
 * Intentional decoy SUID wrapper for /usr/bin/find.
 * Drops real, effective, and saved UID/GID back to the invoking user
 * and sanitizes dangerous environment variables before execv.
 */
int main(int argc, char *argv[]) {
    gid_t rgid = getgid();
    uid_t ruid = getuid();

    if (setresgid(rgid, rgid, rgid) != 0) {
        perror("setresgid");
        return 1;
    }
    if (setresuid(ruid, ruid, ruid) != 0) {
        perror("setresuid");
        return 1;
    }

    unsetenv("LD_PRELOAD");
    unsetenv("LD_LIBRARY_PATH");
    unsetenv("IFS");
    setenv("PATH", "/usr/bin:/bin", 1);

    char **new_argv = calloc((size_t)argc + 1, sizeof(char *));
    if (!new_argv) {
        perror("calloc");
        return 1;
    }

    new_argv[0] = "/usr/bin/find";
    for (int i = 1; i < argc; i++) {
        new_argv[i] = argv[i];
    }
    new_argv[argc] = NULL;

    execv("/usr/bin/find", new_argv);
    perror("execv");
    free(new_argv);
    return 1;
}
